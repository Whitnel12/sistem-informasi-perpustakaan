<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

$error = '';
$success = '';

if (($_SESSION['role'] ?? '') !== 'admin') {
    $error = 'Akses ditolak.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Validators
    $allowedStatus = ['aktif', 'nonaktif'];
    $allowedJkel = ['pria', 'wanita'];

    if ($action === 'add') {
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        $status = trim($_POST['status'] ?? 'aktif');
        $nim = trim($_POST['nim'] ?? '');
        $jkel = trim($_POST['jkel'] ?? '');
        $no_hp = trim($_POST['no_hp'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');

        if ($nama === '' || $username === '' || $password === '') {
            $error = 'Nama lengkap, username, dan password wajib diisi.';
        } elseif (!in_array($status, $allowedStatus, true)) {
            $error = 'Status tidak valid.';
        } elseif ($jkel !== '' && !in_array($jkel, $allowedJkel, true)) {
            $error = 'Jenis kelamin tidak valid.';
        } elseif (mb_strlen($nama) > 150 || mb_strlen($username) > 100) {
            $error = 'Nama maksimal 150, username maksimal 100 karakter.';
        } elseif ($nim !== '' && mb_strlen($nim) > 100) {
            $error = 'NIM maksimal 100 karakter.';
        } elseif ($no_hp !== '' && (mb_strlen($no_hp) > 100 || !preg_match('/^[0-9+ ]{8,20}$/', $no_hp))) {
            $error = 'No HP hanya angka/+/spasi, 8-20 digit, maksimal 100 karakter.';
        } elseif ($alamat !== '' && mb_strlen($alamat) > 100) {
            $error = 'Alamat maksimal 100 karakter.';
        } else {
            // Ensure username unique
            $stmt = $mysqli->prepare('SELECT id_user FROM users WHERE username = ?');
            $stmt->bind_param('s', $username);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($res && $res->num_rows > 0) {
                $error = 'Username sudah digunakan.';
            }
            $stmt->close();

            if ($error === '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $role = 'user';
                $sql = 'INSERT INTO users (username, password, nama_lengkap, role, status, nim, jkel, no_hp, alamat) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)';
                $stmt = $mysqli->prepare($sql);
                // Use NULL for optional fields when empty
                $nimParam = ($nim !== '' ? $nim : null);
                $jkelParam = ($jkel !== '' ? $jkel : null);
                $nohpParam = ($no_hp !== '' ? $no_hp : null);
                $alamatParam = ($alamat !== '' ? $alamat : null);
                $stmt->bind_param('sssssssss', $username, $hash, $nama, $role, $status, $nimParam, $jkelParam, $nohpParam, $alamatParam);
                if ($stmt->execute()) {
                    $success = 'Pengguna berhasil ditambahkan.';
                } else {
                    $error = 'Gagal menambahkan pengguna: ' . $stmt->error;
                }
                $stmt->close();
            }
        }
    }

    if ($action === 'edit') {
        $id = intval($_POST['id'] ?? 0);
        $nama = trim($_POST['nama_lengkap'] ?? '');
        $password = $_POST['password'] ?? '';
        $status = trim($_POST['status'] ?? '');
        $nim = trim($_POST['nim'] ?? '');
        $jkel = trim($_POST['jkel'] ?? '');
        $no_hp = trim($_POST['no_hp'] ?? '');
        $alamat = trim($_POST['alamat'] ?? '');

        if ($id <= 0 || $nama === '') {
            $error = 'ID dan nama lengkap wajib diisi.';
        } elseif ($status !== '' && !in_array($status, $allowedStatus, true)) {
            $error = 'Status tidak valid.';
        } elseif ($jkel !== '' && !in_array($jkel, $allowedJkel, true)) {
            $error = 'Jenis kelamin tidak valid.';
        } elseif (mb_strlen($nama) > 150) {
            $error = 'Nama lengkap maksimal 150 karakter.';
        } elseif ($nim !== '' && mb_strlen($nim) > 100) {
            $error = 'NIM maksimal 100 karakter.';
        } elseif ($no_hp !== '' && (mb_strlen($no_hp) > 100 || !preg_match('/^[0-9+ ]{8,20}$/', $no_hp))) {
            $error = 'No HP hanya angka/+/spasi, 8-20 digit, maksimal 100 karakter.';
        } elseif ($alamat !== '' && mb_strlen($alamat) > 100) {
            $error = 'Alamat maksimal 100 karakter.';
        } else {
            $updates = ['nama_lengkap = ?'];
            $types = 's';
            $params = [$nama];

            if ($status !== '') {
                $updates[] = 'status = ?';
                $types .= 's';
                $params[] = $status;
            }
            if ($nim !== '' || $nim === '') {
                $updates[] = 'nim = ?';
                $types .= 's';
                $params[] = ($nim !== '' ? $nim : null);
            }
            if ($jkel !== '' || $jkel === '') {
                $updates[] = 'jkel = ?';
                $types .= 's';
                $params[] = ($jkel !== '' ? $jkel : null);
            }
            if ($no_hp !== '' || $no_hp === '') {
                $updates[] = 'no_hp = ?';
                $types .= 's';
                $params[] = ($no_hp !== '' ? $no_hp : null);
            }
            if ($alamat !== '' || $alamat === '') {
                $updates[] = 'alamat = ?';
                $types .= 's';
                $params[] = ($alamat !== '' ? $alamat : null);
            }
            if ($password !== '') {
                $updates[] = 'password = ?';
                $types .= 's';
                $params[] = password_hash($password, PASSWORD_DEFAULT);
            }

            $sql = 'UPDATE users SET ' . implode(', ', $updates) . ' WHERE id_user = ?';
            $types .= 'i';
            $params[] = $id;
            $stmt = $mysqli->prepare($sql);
            $stmt->bind_param($types, ...$params);
            if ($stmt->execute()) {
                $success = 'Pengguna berhasil diperbarui.';
            } else {
                $error = 'Gagal memperbarui pengguna: ' . $stmt->error;
            }
            $stmt->close();
        }
    }

    if ($action === 'delete') {
        $id = intval($_POST['id'] ?? 0);
        if ($id <= 0) {
            $error = 'ID tidak valid.';
        } elseif ($id === (int)($_SESSION['user_id'] ?? 0)) {
            $error = 'Tidak dapat menghapus akun sendiri.';
        } else {
            // Do not delete admin accounts
            $stmt = $mysqli->prepare('SELECT role FROM users WHERE id_user = ?');
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $roleRow = $res ? $res->fetch_assoc() : null;
            $stmt->close();

            if (!$roleRow) {
                $error = 'Pengguna tidak ditemukan.';
            } elseif (($roleRow['role'] ?? 'user') === 'admin') {
                $error = 'Tidak dapat menghapus akun admin.';
            } else {
                $stmt = $mysqli->prepare('DELETE FROM users WHERE id_user = ?');
                $stmt->bind_param('i', $id);
                if ($stmt->execute()) {
                    $success = 'Pengguna berhasil dihapus.';
                } else {
                    $error = 'Gagal menghapus pengguna: ' . $stmt->error;
                }
                $stmt->close();
            }
        }
    }
}

// Redirect back with message
if (!empty($error)) {
    header('Location: anggota.php?error=' . urlencode($error));
} else if (!empty($success)) {
    header('Location: anggota.php?success=' . urlencode($success));
} else {
    header('Location: anggota.php');
}
exit();
