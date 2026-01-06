<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Admin guard
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'ID tidak valid']);
    exit;
}

function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

try {
    $pkBuku = buku_pk_col($mysqli);

    // Get peminjaman data
    $stmt = $mysqli->prepare("SELECT * FROM peminjaman WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Data tidak ditemukan']);
        exit;
    }

    $peminjaman = $result->fetch_assoc();
    $stmt->close();

    // Get detail buku
    $stmt = $mysqli->prepare("SELECT d.*, b.judul, b.jumlah as stok_tersedia 
        FROM detail_peminjaman d
        LEFT JOIN buku b ON d.id_buku = b.$pkBuku
        WHERE d.id_peminjaman = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $detail_result = $stmt->get_result();
    $detail_buku = $detail_result->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    // Prepare response
    $response = [
        'id' => $peminjaman['id'],
        'no_peminjaman' => $peminjaman['no_peminjaman'],
        'id_anggota' => $peminjaman['id_anggota'],
        'tanggal_pinjam' => $peminjaman['tanggal_pinjam'],
        'tanggal_kembali' => $peminjaman['tanggal_kembali'],
        'status' => $peminjaman['status'] ?? 'aktif',
        'detail_buku' => $detail_buku
    ];

    header('Content-Type: application/json');
    echo json_encode($response);
} catch (Exception $e) {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Gagal memuat data: ' . $e->getMessage()]);
}
