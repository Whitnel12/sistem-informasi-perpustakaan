<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Admin guard
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../../auth/login.php');
    exit;
}

$action = $_REQUEST['action'] ?? '';

function table_has_column(mysqli $mysqli, string $table, string $column): bool
{
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $colEsc = $mysqli->real_escape_string($column);
    $res = $mysqli->query("SHOW COLUMNS FROM $tableEsc LIKE '$colEsc'");
    return (bool)($res && $res->num_rows > 0);
}

function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

if ($action !== 'return' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: pengembalian_new.php?error=' . urlencode('Aksi tidak valid.'));
    exit;
}

$idPeminjaman = (int)($_POST['id_peminjaman'] ?? 0);
if ($idPeminjaman <= 0) {
    header('Location: pengembalian_new.php?error=' . urlencode('ID peminjaman tidak valid.'));
    exit;
}

$mysqli->begin_transaction();

try {
    // Lock row peminjaman
    $stmt = $mysqli->prepare('SELECT id, no_peminjaman, status FROM peminjaman WHERE id = ? FOR UPDATE');
    $stmt->bind_param('i', $idPeminjaman);
    $stmt->execute();
    $res = $stmt->get_result();
    $p = $res->fetch_assoc();
    $stmt->close();

    if (!$p) {
        throw new Exception('Peminjaman tidak ditemukan.');
    }

    if (($p['status'] ?? '') === 'selesai') {
        throw new Exception('Peminjaman ini sudah selesai.');
    }

    // Ambil detail buku
    $stmt = $mysqli->prepare('SELECT id_buku, jumlah FROM detail_peminjaman WHERE id_peminjaman = ?');
    $stmt->bind_param('i', $idPeminjaman);
    $stmt->execute();
    $res = $stmt->get_result();
    $details = [];
    while ($row = $res->fetch_assoc()) {
        $details[] = $row;
    }
    $stmt->close();

    // Kembalikan stok buku
    $pkBuku = buku_pk_col($mysqli);
    $stmtStok = $mysqli->prepare("UPDATE buku SET jumlah = jumlah + ? WHERE $pkBuku = ?");

    foreach ($details as $d) {
        $idBuku = (int)($d['id_buku'] ?? 0);
        $qty = (int)($d['jumlah'] ?? 0);
        if ($idBuku <= 0 || $qty <= 0) {
            continue;
        }

        $stmtStok->bind_param('ii', $qty, $idBuku);
        if (!$stmtStok->execute()) {
            throw new Exception('Gagal update stok buku: ' . $stmtStok->error);
        }
    }
    $stmtStok->close();

    // Update status peminjaman
    $stmt = $mysqli->prepare("UPDATE peminjaman SET status = 'selesai' WHERE id = ?");
    $stmt->bind_param('i', $idPeminjaman);
    if (!$stmt->execute()) {
        throw new Exception('Gagal update status peminjaman: ' . $stmt->error);
    }
    $stmt->close();

    $mysqli->commit();

    $no = $p['no_peminjaman'] ?? (string)$idPeminjaman;
    header('Location: pengembalian_new.php?success=' . urlencode("Pengembalian berhasil dikonfirmasi ($no)."));
    exit;
} catch (Throwable $e) {
    $mysqli->rollback();
    header('Location: pengembalian_new.php?error=' . urlencode($e->getMessage()));
    exit;
}
