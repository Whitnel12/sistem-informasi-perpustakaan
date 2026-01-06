<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Admin guard similar to kategori/penerbit actions
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: buku.php?error=' . urlencode('Akses ditolak.'));
    exit;
}

// Ensure buku table exists with required columns
$mysqli->query("CREATE TABLE IF NOT EXISTS buku (
    id INT AUTO_INCREMENT PRIMARY KEY,
    judul VARCHAR(255) NOT NULL,
    isbn VARCHAR(50),
    halaman INT DEFAULT 0,
    jumlah INT DEFAULT 0,
    tahun_terbit INT,
    sinopsis TEXT,
    penulis VARCHAR(255),
    id_kategori INT,
    id_penerbit INT,
    gambar VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB");

function ensureColumn($mysqli, $table, $columnDef)
{
    [$name] = explode(' ', $columnDef, 2);
    $name = trim($name);
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $nameEsc = $mysqli->real_escape_string($name);
    $checkSql = "SHOW COLUMNS FROM $tableEsc LIKE '$nameEsc'";
    $res = $mysqli->query($checkSql);
    if ($res && $res->num_rows === 0) {
        $mysqli->query("ALTER TABLE $tableEsc ADD $columnDef");
    }
}
ensureColumn($mysqli, 'buku', 'isbn VARCHAR(50)');
ensureColumn($mysqli, 'buku', 'halaman INT DEFAULT 0');
ensureColumn($mysqli, 'buku', 'jumlah INT DEFAULT 0');
ensureColumn($mysqli, 'buku', 'tahun_terbit INT');
ensureColumn($mysqli, 'buku', 'sinopsis TEXT');
ensureColumn($mysqli, 'buku', 'penulis VARCHAR(255)');
ensureColumn($mysqli, 'buku', 'id_kategori INT');
ensureColumn($mysqli, 'buku', 'id_penerbit INT');
ensureColumn($mysqli, 'buku', 'gambar VARCHAR(255)');
ensureColumn($mysqli, 'buku', 'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
ensureColumn($mysqli, 'buku', 'updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

$action = $_POST['action'] ?? '';
$error = '';
$success = '';

function validate_book(array $d): ?string
{
    if (($d['judul'] ?? '') === '') return 'Judul wajib diisi.';
    if (($d['penulis'] ?? '') === '') return 'Penulis wajib diisi.';
    if (!empty($d['isbn']) && strlen($d['isbn']) > 50) return 'ISBN maksimal 50 karakter.';
    foreach (['halaman', 'jumlah', 'tahun_terbit'] as $f) {
        if ($d[$f] !== '' && !is_null($d[$f]) && !ctype_digit(strval($d[$f]))) return ucfirst(str_replace('_', ' ', $f)) . ' harus angka.';
    }
    if (empty($d['id_kategori'])) return 'Kategori wajib dipilih.';
    if (empty($d['id_penerbit'])) return 'Penerbit wajib dipilih.';
    return null;
}

function penerbit_exists(mysqli $mysqli, int $id): bool
{
    if ($id <= 0) return false;
    $stmt = $mysqli->prepare('SELECT 1 FROM penerbit WHERE id_penerbit = ? LIMIT 1');
    if (!$stmt) return false;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res && $res->num_rows > 0);
    $stmt->close();
    return $exists;
}

function kategori_exists(mysqli $mysqli, int $id): bool
{
    if ($id <= 0) return false;
    $stmt = $mysqli->prepare('SELECT 1 FROM kategori WHERE id_kategori = ? LIMIT 1');
    if (!$stmt) return false;
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $exists = ($res && $res->num_rows > 0);
    $stmt->close();
    return $exists;
}

function upload_cover(?array $file): array
{
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [null, null]; // no file
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return [null, 'Upload gagal (kode ' . $file['error'] . ').'];
    }
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $type = mime_content_type($file['tmp_name']);
    if (!isset($allowed[$type])) return [null, 'Format gambar harus JPG/PNG/WebP.'];
    if ($file['size'] > 2 * 1024 * 1024) return [null, 'Ukuran gambar maksimal 2MB.'];

    $ext = $allowed[$type];
    $uniq = 'book_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $relative = 'uploads/books/' . $uniq;
    $targetDir = realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'books';
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0777, true);
    }
    $targetPath = $targetDir . DIRECTORY_SEPARATOR . $uniq;
    if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
        return [null, 'Gagal menyimpan file gambar.'];
    }
    return [$relative, null];
}

// Detect primary key column name (id or id_buku)
function buku_pk_col(mysqli $mysqli): ?string
{
    $res = $mysqli->query("SHOW COLUMNS FROM `buku` LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM `buku` LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return null;
}

if ($action === 'add') {
    $data = [
        'judul' => trim($_POST['judul'] ?? ''),
        'isbn' => trim($_POST['isbn'] ?? ''),
        'halaman' => trim($_POST['halaman'] ?? ''),
        'jumlah' => trim($_POST['jumlah'] ?? ''),
        'tahun_terbit' => trim($_POST['tahun_terbit'] ?? ''),
        'sinopsis' => trim($_POST['sinopsis'] ?? ''),
        'penulis' => trim($_POST['penulis'] ?? ''),
        'id_kategori' => intval($_POST['id_kategori'] ?? 0),
        'id_penerbit' => intval($_POST['id_penerbit'] ?? 0),
    ];
    if ($msg = validate_book($data)) {
        $error = $msg;
    } else {
        // validate penerbit & kategori exist
        if (!kategori_exists($mysqli, $data['id_kategori'])) {
            $error = 'Kategori tidak ditemukan.';
        } elseif (!penerbit_exists($mysqli, $data['id_penerbit'])) {
            $error = 'Penerbit tidak ditemukan.';
        } else {
            [$coverPath, $uploadErr] = upload_cover($_FILES['gambar'] ?? null);
            if ($uploadErr) {
                $error = $uploadErr;
            } else {
                $sql = 'INSERT INTO buku (judul, isbn, halaman, jumlah, tahun_terbit, sinopsis, penulis, id_kategori, id_penerbit, gambar) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';
                $stmt = $mysqli->prepare($sql);
                $hal = ($data['halaman'] !== '') ? intval($data['halaman']) : null;
                $jum = ($data['jumlah'] !== '') ? intval($data['jumlah']) : 0;
                $thn = ($data['tahun_terbit'] !== '') ? intval($data['tahun_terbit']) : null;
                $stmt->bind_param('ssiiissiis', $data['judul'], $data['isbn'], $hal, $jum, $thn, $data['sinopsis'], $data['penulis'], $data['id_kategori'], $data['id_penerbit'], $coverPath);
                if ($stmt->execute()) {
                    $success = 'Buku berhasil ditambahkan.';
                } else {
                    $error = 'Gagal menambahkan buku: ' . $stmt->error;
                    // cleanup uploaded image
                    if ($coverPath) @unlink(realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $coverPath));
                }
                $stmt->close();
            }
        }
    }
}

if ($action === 'edit') {
    $pk = buku_pk_col($mysqli);
    $id = intval($_POST['id'] ?? 0);
    if (!$pk || $id <= 0) {
        $error = 'ID buku tidak valid.';
    } else {
        $data = [
            'judul' => trim($_POST['judul'] ?? ''),
            'isbn' => trim($_POST['isbn'] ?? ''),
            'halaman' => trim($_POST['halaman'] ?? ''),
            'jumlah' => trim($_POST['jumlah'] ?? ''),
            'tahun_terbit' => trim($_POST['tahun_terbit'] ?? ''),
            'sinopsis' => trim($_POST['sinopsis'] ?? ''),
            'penulis' => trim($_POST['penulis'] ?? ''),
            'id_kategori' => intval($_POST['id_kategori'] ?? 0),
            'id_penerbit' => intval($_POST['id_penerbit'] ?? 0),
        ];
        if ($msg = validate_book($data)) {
            $error = $msg;
        } else {
            // validate kategori & penerbit exist
            if (!kategori_exists($mysqli, $data['id_kategori'])) {
                $error = 'Kategori tidak ditemukan.';
            } elseif (!penerbit_exists($mysqli, $data['id_penerbit'])) {
                $error = 'Penerbit tidak ditemukan.';
            } else {
                // get current cover
                $stmt0 = $mysqli->prepare("SELECT gambar FROM buku WHERE $pk = ? LIMIT 1");
                $stmt0->bind_param('i', $id);
                $stmt0->execute();
                $res0 = $stmt0->get_result();
                $row0 = $res0 ? $res0->fetch_assoc() : null;
                $oldCover = $row0['gambar'] ?? null;
                $stmt0->close();

                [$newCover, $uploadErr] = upload_cover($_FILES['gambar'] ?? null);
                if ($uploadErr) {
                    $error = $uploadErr;
                } else {
                    $coverToSave = $newCover ?? $oldCover;
                    $sql = "UPDATE buku SET judul = ?, isbn = ?, halaman = ?, jumlah = ?, tahun_terbit = ?, sinopsis = ?, penulis = ?, id_kategori = ?, id_penerbit = ?, gambar = ? WHERE $pk = ?";
                    $stmt = $mysqli->prepare($sql);
                    $hal = ($data['halaman'] !== '') ? intval($data['halaman']) : null;
                    $jum = ($data['jumlah'] !== '') ? intval($data['jumlah']) : 0;
                    $thn = ($data['tahun_terbit'] !== '') ? intval($data['tahun_terbit']) : null;
                    $stmt->bind_param('ssiiissiisi', $data['judul'], $data['isbn'], $hal, $jum, $thn, $data['sinopsis'], $data['penulis'], $data['id_kategori'], $data['id_penerbit'], $coverToSave, $id);
                    if ($stmt->execute()) {
                        $success = 'Buku berhasil diperbarui.';
                        if ($newCover && $oldCover && $oldCover !== $newCover) {
                            @unlink(realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldCover));
                        }
                    } else {
                        $error = 'Gagal memperbarui buku: ' . $stmt->error;
                        if ($newCover) @unlink(realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $newCover));
                    }
                    $stmt->close();
                }
            }
        }
    }
}

if ($action === 'delete') {
    $pk = buku_pk_col($mysqli);
    $id = intval($_POST['id'] ?? 0);
    if (!$pk || $id <= 0) {
        $error = 'ID buku tidak valid.';
    } else {
        // get current cover
        $stmt0 = $mysqli->prepare("SELECT gambar FROM buku WHERE $pk = ? LIMIT 1");
        $stmt0->bind_param('i', $id);
        $stmt0->execute();
        $res0 = $stmt0->get_result();
        $row0 = $res0 ? $res0->fetch_assoc() : null;
        $oldCover = $row0['gambar'] ?? null;
        $stmt0->close();

        $stmt = $mysqli->prepare("DELETE FROM buku WHERE $pk = ?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $success = 'Buku berhasil dihapus.';
            if ($oldCover) @unlink(realpath(__DIR__ . '/../../') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $oldCover));
        } else {
            $error = 'Gagal menghapus buku: ' . $stmt->error;
        }
        $stmt->close();
    }
}

// Redirect back with message
if (!empty($error)) {
    header('Location: buku.php?error=' . urlencode($error));
} elseif (!empty($success)) {
    header('Location: buku.php?success=' . urlencode($success));
} else {
    header('Location: buku.php');
}
exit;
