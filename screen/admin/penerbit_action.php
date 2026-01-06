<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Admin guard
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: penerbit.php?error=' . urlencode('Akses ditolak.'));
    exit;
}

// Ensure table exists per provided schema
$mysqli->query('CREATE TABLE IF NOT EXISTS penerbit (
    id_penerbit INT AUTO_INCREMENT PRIMARY KEY,
    penerbit VARCHAR(150) NOT NULL,
    alamat VARCHAR(255),
    kota VARCHAR(100),
    provinsi_penerbit VARCHAR(100),
    negara_penerbit VARCHAR(100),
    tanggal_input DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB');

$action = $_POST['action'] ?? '';
$error = '';
$success = '';

function validate_fields(array $data): ?string
{
    $penerbit = $data['penerbit'] ?? '';
    $alamat = $data['alamat'] ?? '';
    $kota = $data['kota'] ?? '';
    $provinsi = $data['provinsi_penerbit'] ?? '';
    $negara = $data['negara_penerbit'] ?? '';

    if ($penerbit === '') return 'Nama penerbit wajib diisi.';
    if (mb_strlen($penerbit) > 150) return 'Nama penerbit maksimal 150 karakter.';
    if (mb_strlen($alamat) > 255) return 'Alamat maksimal 255 karakter.';
    if (mb_strlen($kota) > 100) return 'Kota maksimal 100 karakter.';
    if (mb_strlen($provinsi) > 100) return 'Provinsi maksimal 100 karakter.';
    if (mb_strlen($negara) > 100) return 'Negara maksimal 100 karakter.';
    return null;
}

if ($action === 'add') {
    $data = [
        'penerbit' => trim($_POST['penerbit'] ?? ''),
        'alamat' => trim($_POST['alamat'] ?? ''),
        'kota' => trim($_POST['kota'] ?? ''),
        'provinsi_penerbit' => trim($_POST['provinsi_penerbit'] ?? ''),
        'negara_penerbit' => trim($_POST['negara_penerbit'] ?? ''),
    ];

    if ($msg = validate_fields($data)) {
        $error = $msg;
    } else {
        // Prevent duplicates (case-insensitive) on penerbit name
        $stmt = $mysqli->prepare('SELECT id_penerbit FROM penerbit WHERE LOWER(penerbit) = LOWER(?) LIMIT 1');
        $stmt->bind_param('s', $data['penerbit']);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $error = 'Nama penerbit sudah ada.';
        }
        $stmt->close();

        if ($error === '') {
            $stmt = $mysqli->prepare('INSERT INTO penerbit (penerbit, alamat, kota, provinsi_penerbit, negara_penerbit) VALUES (?, ?, ?, ?, ?)');
            $stmt->bind_param('sssss', $data['penerbit'], $data['alamat'], $data['kota'], $data['provinsi_penerbit'], $data['negara_penerbit']);
            if ($stmt->execute()) {
                $success = 'Penerbit berhasil ditambahkan.';
            } else {
                $error = 'Gagal menambahkan penerbit: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

if ($action === 'edit') {
    $id = intval($_POST['id_penerbit'] ?? 0);
    $data = [
        'penerbit' => trim($_POST['penerbit'] ?? ''),
        'alamat' => trim($_POST['alamat'] ?? ''),
        'kota' => trim($_POST['kota'] ?? ''),
        'provinsi_penerbit' => trim($_POST['provinsi_penerbit'] ?? ''),
        'negara_penerbit' => trim($_POST['negara_penerbit'] ?? ''),
    ];

    if ($id <= 0) {
        $error = 'ID penerbit tidak valid.';
    } elseif ($msg = validate_fields($data)) {
        $error = $msg;
    } else {
        // Prevent duplicates except current
        $stmt = $mysqli->prepare('SELECT id_penerbit FROM penerbit WHERE LOWER(penerbit) = LOWER(?) AND id_penerbit <> ? LIMIT 1');
        $stmt->bind_param('si', $data['penerbit'], $id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $error = 'Nama penerbit sudah ada.';
        }
        $stmt->close();

        if ($error === '') {
            $stmt = $mysqli->prepare('UPDATE penerbit SET penerbit = ?, alamat = ?, kota = ?, provinsi_penerbit = ?, negara_penerbit = ? WHERE id_penerbit = ?');
            $stmt->bind_param('sssssi', $data['penerbit'], $data['alamat'], $data['kota'], $data['provinsi_penerbit'], $data['negara_penerbit'], $id);
            if ($stmt->execute()) {
                $success = 'Penerbit berhasil diperbarui.';
            } else {
                $error = 'Gagal memperbarui penerbit: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

if ($action === 'delete') {
    $id = intval($_POST['id_penerbit'] ?? 0);
    if ($id <= 0) {
        $error = 'ID penerbit tidak valid.';
    } else {
        // Prevent deleting penerbit if any buku reference it
        $stmtChk = $mysqli->prepare('SELECT COUNT(*) AS cnt FROM buku WHERE id_penerbit = ?');
        $stmtChk->bind_param('i', $id);
        $stmtChk->execute();
        $resChk = $stmtChk->get_result();
        $cnt = 0;
        if ($resChk && $row = $resChk->fetch_assoc()) $cnt = (int)$row['cnt'];
        $stmtChk->close();

        if ($cnt > 0) {
            $error = 'Tidak dapat menghapus penerbit ini karena masih dipakai oleh ' . $cnt . ' buku.';
        } else {
            $stmt = $mysqli->prepare('DELETE FROM penerbit WHERE id_penerbit = ?');
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                $success = 'Penerbit berhasil dihapus.';
            } else {
                $error = 'Gagal menghapus penerbit: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Redirect back with message
if (!empty($error)) {
    header('Location: penerbit.php?error=' . urlencode($error));
} elseif (!empty($success)) {
    header('Location: penerbit.php?success=' . urlencode($success));
} else {
    header('Location: penerbit.php');
}
exit;
