<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Admin guard
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: kategori.php?error=' . urlencode('Akses ditolak.'));
    exit;
}

// Ensure table exists per provided schema
$mysqli->query('CREATE TABLE IF NOT EXISTS kategori (
    id_kategori INT AUTO_INCREMENT PRIMARY KEY,
    nama_kategori VARCHAR(100) NOT NULL,
    tanggal_input DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB');

$action = $_POST['action'] ?? '';
$error = '';
$success = '';

function validate_nama(string $nama): ?string
{
    if ($nama === '') return 'Nama kategori wajib diisi.';
    if (mb_strlen($nama) > 100) return 'Nama kategori maksimal 100 karakter.';
    return null;
}

if ($action === 'add') {
    $nama = trim($_POST['nama_kategori'] ?? '');
    if ($msg = validate_nama($nama)) {
        $error = $msg;
    } else {
        // Prevent duplicates (case-insensitive)
        $stmt = $mysqli->prepare('SELECT id_kategori FROM kategori WHERE LOWER(nama_kategori) = LOWER(?) LIMIT 1');
        $stmt->bind_param('s', $nama);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $error = 'Nama kategori sudah ada.';
        }
        $stmt->close();

        if ($error === '') {
            $stmt = $mysqli->prepare('INSERT INTO kategori (nama_kategori) VALUES (?)');
            $stmt->bind_param('s', $nama);
            if ($stmt->execute()) {
                $success = 'Kategori berhasil ditambahkan.';
            } else {
                $error = 'Gagal menambahkan kategori: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

if ($action === 'edit') {
    $id = intval($_POST['id_kategori'] ?? 0);
    $nama = trim($_POST['nama_kategori'] ?? '');
    if ($id <= 0) {
        $error = 'ID kategori tidak valid.';
    } elseif ($msg = validate_nama($nama)) {
        $error = $msg;
    } else {
        // Prevent duplicates except current
        $stmt = $mysqli->prepare('SELECT id_kategori FROM kategori WHERE LOWER(nama_kategori) = LOWER(?) AND id_kategori <> ? LIMIT 1');
        $stmt->bind_param('si', $nama, $id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res && $res->num_rows > 0) {
            $error = 'Nama kategori sudah ada.';
        }
        $stmt->close();

        if ($error === '') {
            $stmt = $mysqli->prepare('UPDATE kategori SET nama_kategori = ? WHERE id_kategori = ?');
            $stmt->bind_param('si', $nama, $id);
            if ($stmt->execute()) {
                $success = 'Kategori berhasil diperbarui.';
            } else {
                $error = 'Gagal memperbarui kategori: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

if ($action === 'delete') {
    $id = intval($_POST['id_kategori'] ?? 0);
    if ($id <= 0) {
        $error = 'ID kategori tidak valid.';
    } else {
        // Prevent deleting kategori if any buku reference it
        $stmtChk = $mysqli->prepare('SELECT COUNT(*) AS cnt FROM buku WHERE id_kategori = ?');
        $stmtChk->bind_param('i', $id);
        $stmtChk->execute();
        $resChk = $stmtChk->get_result();
        $cnt = 0;
        if ($resChk && $row = $resChk->fetch_assoc()) $cnt = (int)$row['cnt'];
        $stmtChk->close();

        if ($cnt > 0) {
            $error = 'Tidak dapat menghapus kategori ini karena masih dipakai oleh ' . $cnt . ' buku.';
        } else {
            $stmt = $mysqli->prepare('DELETE FROM kategori WHERE id_kategori = ?');
            $stmt->bind_param('i', $id);
            if ($stmt->execute()) {
                $success = 'Kategori berhasil dihapus.';
            } else {
                $error = 'Gagal menghapus kategori: ' . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Redirect back with message
if (!empty($error)) {
    header('Location: kategori.php?error=' . urlencode($error));
} elseif (!empty($success)) {
    header('Location: kategori.php?success=' . urlencode($success));
} else {
    header('Location: kategori.php');
}
exit;
