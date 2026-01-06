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

$id = (int)($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: peminjaman_new.php?error=' . urlencode('ID peminjaman tidak valid.'));
    exit;
}

function table_has_column(mysqli $mysqli, string $table, string $column): bool
{
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $colEsc = $mysqli->real_escape_string($column);
    $res = $mysqli->query("SHOW COLUMNS FROM $tableEsc LIKE '$colEsc'");
    return (bool)($res && $res->num_rows > 0);
}

function table_exists(mysqli $mysqli, string $table): bool
{
    $tableEsc = $mysqli->real_escape_string($table);
    $res = $mysqli->query("SHOW TABLES LIKE '$tableEsc'");
    return (bool)($res && $res->num_rows > 0);
}

function vtext($value): string
{
    $s = trim((string)($value ?? ''));
    return $s === '' ? '-' : $s;
}

function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

// Users columns (optional)
$hasNim = table_has_column($mysqli, 'users', 'nim');
$hasHp = table_has_column($mysqli, 'users', 'no_hp');
$hasAlamat = table_has_column($mysqli, 'users', 'alamat');
$hasEmail = table_has_column($mysqli, 'users', 'email');
$hasUsername = table_has_column($mysqli, 'users', 'username');
$selNim = $hasNim ? 'u.nim' : "'' AS nim";
$selHp = $hasHp ? 'u.no_hp' : "'' AS no_hp";
$selAlamat = $hasAlamat ? 'u.alamat' : "'' AS alamat";
$selEmail = $hasEmail ? 'u.email' : "'' AS email";
$selUsername = $hasUsername ? 'u.username' : "'' AS username";

// Master
$stmt = $mysqli->prepare("SELECT p.*, u.nama_lengkap, $selUsername, $selNim, $selHp, $selAlamat, $selEmail
    FROM peminjaman p
    LEFT JOIN users u ON p.id_anggota = u.id_user
    WHERE p.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$p = $res->fetch_assoc();
$stmt->close();

if (!$p) {
    header('Location: peminjaman_new.php?error=' . urlencode('Peminjaman tidak ditemukan.'));
    exit;
}

// Detail
$pkBuku = buku_pk_col($mysqli);
$hasIsbn = table_has_column($mysqli, 'buku', 'isbn');
$hasPenulis = table_has_column($mysqli, 'buku', 'penulis');
$hasTahun = table_has_column($mysqli, 'buku', 'tahun_terbit');
$hasHalaman = table_has_column($mysqli, 'buku', 'halaman');
$hasGambar = table_has_column($mysqli, 'buku', 'gambar');
$hasIdKategori = table_has_column($mysqli, 'buku', 'id_kategori');
$hasIdPenerbit = table_has_column($mysqli, 'buku', 'id_penerbit');

$hasKategoriTable = table_exists($mysqli, 'kategori');
$hasPenerbitTable = table_exists($mysqli, 'penerbit');

$selIsbn = $hasIsbn ? 'b.isbn' : "'' AS isbn";
$selPenulis = $hasPenulis ? 'b.penulis' : "'' AS penulis";
$selTahun = $hasTahun ? 'b.tahun_terbit' : "NULL AS tahun_terbit";
$selHalaman = $hasHalaman ? 'b.halaman' : "NULL AS halaman";
$selGambar = $hasGambar ? 'b.gambar' : "'' AS gambar";

$selKategori = ($hasKategoriTable && $hasIdKategori) ? 'k.nama_kategori' : "'' AS nama_kategori";
$selPenerbit = ($hasPenerbitTable && $hasIdPenerbit) ? 'p2.penerbit' : "'' AS nama_penerbit";

$joinKategori = ($hasKategoriTable && $hasIdKategori) ? ' LEFT JOIN kategori k ON b.id_kategori = k.id_kategori ' : ' ';
$joinPenerbit = ($hasPenerbitTable && $hasIdPenerbit) ? ' LEFT JOIN penerbit p2 ON b.id_penerbit = p2.id_penerbit ' : ' ';

$sqlDetail = "SELECT d.id_detail, d.id_buku, d.jumlah, d.keterangan,
        b.judul,
        $selIsbn,
        $selPenulis,
        $selKategori,
        $selPenerbit,
        $selTahun,
        $selHalaman,
        $selGambar
    FROM detail_peminjaman d
    LEFT JOIN buku b ON d.id_buku = b.$pkBuku
    $joinKategori
    $joinPenerbit
    WHERE d.id_peminjaman = ?";

$stmt = $mysqli->prepare($sqlDetail);
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$details = [];
while ($row = $res->fetch_assoc()) {
    $details[] = $row;
}
$stmt->close();

$totalBuku = 0;
foreach ($details as $d) {
    $totalBuku += (int)($d['jumlah'] ?? 0);
}

$today = date('Y-m-d');
$statusTampil = ($p['status'] ?? 'aktif');
if ($statusTampil !== 'selesai' && $today > ($p['tanggal_kembali'] ?? $today)) {
    $statusTampil = 'terlambat';
}

$badgeClass = $statusTampil === 'selesai' ? 'bg-success' : ($statusTampil === 'terlambat' ? 'bg-danger' : 'bg-warning text-dark');
$icon = $statusTampil === 'selesai' ? 'check-circle' : ($statusTampil === 'terlambat' ? 'exclamation-triangle' : 'hourglass-split');

$diff = (new DateTime($today))->diff(new DateTime($p['tanggal_kembali'] ?? $today));
$days = (int)$diff->format('%r%a');
$deadlineText = $days < 0 ? ('Terlambat ' . abs($days) . ' hari') : ($days . ' hari lagi');

$canProcess = (($p['status'] ?? '') !== 'selesai');

$anggotaNama = vtext($p['nama_lengkap'] ?? '');
$anggotaUsername = vtext($p['username'] ?? '');
$anggotaNim = vtext($p['nim'] ?? '');
$anggotaHp = vtext($p['no_hp'] ?? '');
$anggotaAlamat = vtext($p['alamat'] ?? '');
$anggotaEmail = vtext($p['email'] ?? '');

$judulList = [];
foreach ($details as $d) {
    $j = trim((string)($d['judul'] ?? ''));
    if ($j !== '') $judulList[$j] = true;
}
$judulList = array_keys($judulList);
sort($judulList);
$ringkasBuku = '-';
if (!empty($judulList)) {
    $slice = array_slice($judulList, 0, 2);
    $ringkasBuku = implode(', ', $slice);
    if (count($judulList) > 2) {
        $ringkasBuku .= '…';
    }
}

$avatarLetter = strtoupper(substr(($anggotaNama !== '-' ? $anggotaNama : ($anggotaUsername !== '-' ? $anggotaUsername : 'A')), 0, 1));
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Peminjaman - SIP</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --sidebar-width: 260px;
            --sidebar-collapsed-width: 70px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #ffffff;
            overflow-x: hidden;
        }

        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: var(--sidebar-width);
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: white;
            z-index: 1000;
            overflow-y: auto;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
        }

        .sidebar::-webkit-scrollbar {
            width: 6px;
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.1);
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, 0.3);
            border-radius: 3px;
        }

        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .sidebar-header i {
            font-size: 2rem;
            color: var(--primary-color);
        }

        .sidebar-header h4 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600;
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-item {
            margin: 5px 15px;
        }

        .menu-link {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: rgba(255, 255, 255, 0.7);
            text-decoration: none;
            border-radius: 10px;
            transition: all 0.3s ease;
            gap: 12px;
        }

        .menu-link:hover {
            background: rgba(255, 255, 255, 0.1);
            color: white;
        }

        .menu-link.active {
            background: rgba(99, 102, 241, 0.2);
            color: var(--primary-color);
            border-left: 3px solid var(--primary-color);
        }

        .menu-link.active i {
            color: var(--primary-color);
        }

        .menu-link i {
            font-size: 1.2rem;
            width: 24px;
            text-align: center;
            transition: color 0.3s ease;
        }

        .menu-link span {
            font-size: 0.95rem;
            font-weight: 500;
        }

        .menu-section {
            margin-top: 25px;
            padding: 0 15px;
        }

        .menu-section-title {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: rgba(255, 255, 255, 0.5);
            margin-bottom: 10px;
            padding: 0 15px;
            font-weight: 600;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            background-color: #ffffff;
            transition: all 0.3s ease;
        }

        .top-navbar {
            background: white;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .navbar-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #1e293b;
            cursor: pointer;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary-color);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
        }

        .content-area {
            padding: 30px;
        }

        .page-header {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            margin-bottom: 25px;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9375rem;
            transition: all 0.3s;
            box-shadow: 0 2px 8px rgba(99, 102, 241, 0.25);
        }

        .btn-primary-custom:hover {
            background: linear-gradient(135deg, #4f46e5 0%, #4338ca 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.35);
            color: white;
        }

        .btn-outline-custom {
            border: 2px solid #e2e8f0;
            background: white;
            color: #1e293b;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9375rem;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-outline-custom:hover {
            border-color: #6366f1;
            background: #f8fafc;
            color: #6366f1;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.15);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 600;
            letter-spacing: 0.02em;
        }

        .data-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 25px;
        }

        .detail-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding-bottom: 24px;
            border-bottom: 2px solid #f1f5f9;
            margin-bottom: 30px;
        }

        .detail-header h1 {
            font-size: 1.75rem;
            font-weight: 700;
            color: #1e293b;
            margin: 0;
            letter-spacing: -0.02em;
        }

        .detail-header p {
            font-size: 0.9rem;
            color: #64748b;
            margin: 6px 0 0;
        }

        .content-wrap {
            display: grid;
            gap: 24px;
        }

        .section-card {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 28px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.05);
            transition: all 0.2s ease;
        }

        .section-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-color: #cbd5e1;
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid #f1f5f9;
        }

        .section-header h3 {
            font-size: 1.125rem;
            font-weight: 700;
            margin: 0;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .section-header h3 i {
            color: #6366f1;
            font-size: 1.25rem;
        }

        .section-label {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }

        .section-value {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-primary);
            line-height: 1.2;
        }

        .people-card {
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            padding: 14px;
            background: #ffffff;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .avatar {
            width: 44px;
            height: 44px;
            border-radius: 14px;
            background: rgba(99, 102, 241, 0.12);
            color: var(--primary-color);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
        }

        .field {
            margin-top: 14px;
        }

        .field label {
            display: block;
            color: #64748b;
            font-weight: 800;
            font-size: .82rem;
            margin-bottom: 6px;
        }

        .field-value {
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 12px 12px;
            background: #ffffff;
            color: #1e293b;
            font-weight: 800;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }

        .field-hint {
            color: #94a3b8;
            font-weight: 700;
            font-size: .8rem;
        }

        .preview-top {
            padding: 14px 18px;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .preview-title {
            font-weight: 900;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .preview-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }

        .preview-body {
            padding: 18px;
            background: #f8fafc;
            border-bottom-left-radius: 18px;
            border-bottom-right-radius: 18px;
        }

        .paper {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            padding: 18px;
            max-width: 720px;
            margin: 0 auto;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.06);
        }

        .paper-title {
            font-weight: 900;
            color: #1e293b;
            letter-spacing: .2px;
        }

        .paper-meta {
            color: #64748b;
            font-weight: 700;
            font-size: .85rem;
        }

        .paper-kv {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
            margin-top: 14px;
        }

        .paper-kv-item {
            border-top: 1px solid #e5e7eb;
            padding-top: 12px;
        }

        .paper-kv-label {
            color: #94a3b8;
            font-weight: 800;
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .7px;
        }

        .paper-kv-value {
            color: #1e293b;
            font-weight: 800;
            margin-top: 4px;
        }

        .detail-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .detail-item {
            display: flex;
            gap: 16px;
            padding: 20px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            transition: all 0.2s ease;
        }

        .detail-item:hover {
            background: white;
            border-color: #6366f1;
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.1);
            transform: translateX(4px);
        }

        .detail-number {
            font-size: 1rem;
            font-weight: 700;
            color: #6366f1;
            min-width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(99, 102, 241, 0.1);
            border-radius: 8px;
        }

        .detail-content {
            flex: 1;
        }

        .detail-title {
            font-weight: 700;
            font-size: 1.0625rem;
            color: #1e293b;
            margin-bottom: 12px;
            line-height: 1.4;
        }

        .detail-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 10px 20px;
            margin-top: 12px;
        }

        .detail-meta-item {
            font-size: 0.875rem;
            color: #64748b;
            line-height: 1.6;
        }

        .detail-meta-label {
            font-weight: 600;
            color: #64748b;
        }

        .detail-meta-value {
            font-weight: 600;
            color: #1e293b;
        }

        .detail-qty {
            font-size: 1.125rem;
            font-weight: 700;
            color: #6366f1;
            min-width: 70px;
            text-align: right;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(99, 102, 241, 0.1);
            border-radius: 8px;
            padding: 8px 12px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 6px;
            padding: 16px;
            background: #f8fafc;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            transition: all 0.2s ease;
        }

        .info-item:hover {
            background: white;
            border-color: #6366f1;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.1);
        }

        .info-label {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748b;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .info-label i {
            font-size: 0.875rem;
            color: #6366f1;
        }

        .info-value {
            font-size: 0.9375rem;
            font-weight: 600;
            color: #1e293b;
            word-break: break-word;
        }

        .page-title {
            font-size: 1.75rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 18px;
        }

        .page-subtitle {
            color: #64748b;
            font-weight: 600;
            font-size: .95rem;
        }

        .hero-card {
            border-radius: 18px;
            background: white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 22px;
            border: 1px solid #e5e7eb;
        }

        .hero-kicker {
            color: #64748b;
            font-size: .85rem;
            font-weight: 700;
            letter-spacing: .3px;
            text-transform: uppercase;
        }

        .hero-title {
            color: #1e293b;
            font-size: 1.55rem;
            font-weight: 800;
            margin: 6px 0 2px;
        }

        .pill {
            border-radius: 999px;
            padding: 10px 14px;
            font-weight: 700;
            border: 1px solid rgba(0, 0, 0, 0.04);
        }

        .stat-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
        }

        .stat-card {
            border-radius: 16px;
            background: white;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 16px;
            border: 1px solid #e5e7eb;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(99, 102, 241, 0.12);
            color: var(--primary-color);
            font-size: 1.1rem;
        }

        .stat-label {
            color: #64748b;
            font-size: .85rem;
            font-weight: 700;
            margin-top: 10px;
        }

        .stat-value {
            color: #1e293b;
            font-size: 1.15rem;
            font-weight: 800;
            margin-top: 2px;
        }

        .section-title {
            display: flex;
            align-items: center;
            gap: 10px;
            color: #1e293b;
            font-weight: 800;
            font-size: 1.05rem;
            margin-bottom: 12px;
        }

        .data-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 22px;
            border: 1px solid #e5e7eb;
        }

        .kv-grid {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 12px;
        }

        .kv-item {
            padding: 12px 12px;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            background: #ffffff;
        }

        .kv-label {
            color: #64748b;
            font-size: .8rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .kv-value {
            margin-top: 6px;
            color: #1e293b;
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 16px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .info-label {
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: var(--text-secondary);
        }

        .info-value {
            font-size: 0.9375rem;
            font-weight: 500;
            color: var(--text-primary);
        }

        .book-cover {
            width: 44px;
            height: 56px;
            border-radius: 10px;
            object-fit: cover;
            background: #f1f5f9;
            border: 1px solid #e5e7eb;
        }

        .cover-placeholder {
            width: 44px;
            height: 56px;
            border-radius: 10px;
            background: #f1f5f9;
            border: 1px solid #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #94a3b8;
        }

        .book-title {
            font-weight: 800;
            color: #1e293b;
            margin-bottom: 2px;
        }

        .book-meta {
            color: #64748b;
            font-size: .85rem;
            font-weight: 600;
        }

        .book-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }

        .soft-badge {
            border-radius: 999px;
            padding: 6px 10px;
            font-weight: 700;
            font-size: .8rem;
        }

        .book-list {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .book-item {
            border: 1px solid #e5e7eb;
            border-radius: 16px;
            background: #ffffff;
            padding: 14px;
            transition: transform .12s ease, box-shadow .12s ease;
        }

        .book-item:hover {
            transform: translateY(-1px);
            box-shadow: 0 6px 18px rgba(0, 0, 0, 0.06);
        }

        .book-right {
            min-width: 96px;
            display: flex;
            justify-content: flex-end;
            align-items: flex-start;
        }

        @media (max-width: 992px) {
            .stat-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .kv-grid {
                grid-template-columns: 1fr;
            }

            .split-grid {
                grid-template-columns: 1fr;
            }

            .paper-kv {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .stat-grid {
                grid-template-columns: 1fr;
            }
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.25);
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(99, 102, 241, 0.35);
            color: white;
        }

        .btn-outline-custom {
            border: 2px solid var(--primary-color);
            background: white;
            color: var(--primary-color);
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-outline-custom:hover {
            background: var(--primary-color);
            color: white;
            border-color: var(--primary-color);
            transform: translateY(-2px);
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.8125rem;
            font-weight: 500;
        }

        .status-aktif {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
            border: 1px solid #fbbf24;
        }

        .status-selesai {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border: 1px solid #34d399;
        }

        .status-terlambat {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border: 1px solid #f87171;
        }

        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }

            .sidebar.show {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
            }

            .navbar-toggle {
                display: block;
            }
        }
    </style>
</head>

<body>
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <i class="bi bi-book-half"></i>
            <h4>SIP</h4>
        </div>

        <nav class="sidebar-menu">
            <div class="menu-item">
                <a href="dashboard.php" class="menu-link">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </div>

            <div class="menu-section">
                <div class="menu-section-title">Transaksi</div>
                <div class="menu-item">
                    <a href="peminjaman_new.php" class="menu-link active">
                        <i class="bi bi-arrow-up-circle"></i>
                        <span>Peminjaman</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="pengembalian_new.php" class="menu-link">
                        <i class="bi bi-arrow-down-circle"></i>
                        <span>Pengembalian</span>
                    </a>
                </div>
            </div>

            <div class="menu-section">
                <div class="menu-section-title">Master</div>
                <div class="menu-item">
                    <a href="anggota.php" class="menu-link">
                        <i class="bi bi-people"></i>
                        <span>Anggota</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="buku.php" class="menu-link">
                        <i class="bi bi-book"></i>
                        <span>Buku</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="kategori.php" class="menu-link">
                        <i class="bi bi-tags"></i>
                        <span>Kategori</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="penerbit.php" class="menu-link">
                        <i class="bi bi-buildings"></i>
                        <span>Penerbit</span>
                    </a>
                </div>
            </div>
        </nav>
    </aside>

    <div class="main-content">
        <div class="top-navbar">
            <button class="navbar-toggle" id="sidebarToggle">
                <i class="bi bi-list"></i>
            </button>
            <div class="user-info">
                <div class="user-avatar">
                    <?php echo strtoupper(substr($_SESSION['username'] ?? 'A', 0, 1)); ?>
                </div>
                <div>
                    <div style="font-weight: 600; color: #1e293b;">
                        <?php echo htmlspecialchars($_SESSION['username'] ?? 'Admin'); ?>
                    </div>
                    <div style="font-size: 0.85rem; color: #64748b;">Administrator</div>
                </div>
                <a href="../../auth/logout.php" class="btn btn-sm btn-outline-danger" style="margin-left: 10px;">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </div>
        </div>

        <div class="content-area">
            <!-- Header -->
            <div class="detail-header">
                <div>
                    <h1 style="font-size: 1.5rem; font-weight: 600; color: #1e293b; margin: 0;">Detail
                        Peminjaman</h1>
                    <p style="font-size: 0.875rem; color: #64748b; margin: 4px 0 0;">ID:
                        <?php echo htmlspecialchars(vtext($p['no_peminjaman'] ?? '')); ?></p>
                </div>
                <div class="d-flex gap-2 align-items-center" style="flex-wrap: wrap;">
                    <span class="status-badge status-<?php echo $statusTampil; ?>">
                        <i class="bi bi-<?php echo $icon; ?>"></i><?php echo ucfirst($statusTampil); ?>
                    </span>
                    <a href="peminjaman_new.php" class="btn-outline-custom">
                        <i class="bi bi-arrow-left"></i> Kembali
                    </a>
                    <?php if ($canProcess): ?>
                        <form method="POST" action="peminjaman_action_new.php" class="m-0" style="display: inline-block;">
                            <input type="hidden" name="action" value="cancel">
                            <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                            <button type="submit" class="btn-outline-custom"
                                style="border-color: #dc2626 !important; color: #dc2626 !important;"
                                onclick="return confirm('Batalkan peminjaman ini? Stok buku akan dikembalikan.');">
                                <i class="bi bi-x-circle"></i> Batalkan
                            </button>
                        </form>
                        <a class="btn-primary-custom" href="pengembalian_new.php?id=<?php echo (int)$p['id']; ?>"
                            style="background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%) !important; color: white !important; box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3) !important; display: inline-flex !important;">
                            <i class="bi bi-check-circle"></i> Selesaikan Peminjaman
                        </a>
                    <?php else: ?>
                        <div
                            style="background: #dcfce7; padding: 10px 16px; border-radius: 8px; color: #166534; font-size: 0.875rem; border: 1px solid #86efac; display: flex; align-items: center; gap: 8px;">
                            <i class="bi bi-check-circle-fill" style="font-size: 1.2rem;"></i>
                            <span><strong>Peminjaman Selesai</strong> - Buku telah dikembalikan</span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="content-wrap">
                <!-- Informasi Peminjam -->
                <div class="section-card">
                    <div class="section-header">
                        <h3
                            style="font-size: 1rem; font-weight: 600; margin: 0; color: var(--text-primary); display: flex; align-items: center; gap: 8px;">
                            <i class="bi bi-person-circle" style="color: var(--accent-color);"></i>
                            Informasi Peminjam
                        </h3>
                    </div>
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-person-fill me-1"></i>Nama Lengkap</div>
                            <div class="info-value"><?php echo htmlspecialchars($anggotaNama); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-card-heading me-1"></i>NIM</div>
                            <div class="info-value"><?php echo htmlspecialchars($anggotaNim); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-person-badge me-1"></i>Username</div>
                            <div class="info-value"><?php echo htmlspecialchars($anggotaUsername); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-envelope me-1"></i>Email</div>
                            <div class="info-value"><?php echo htmlspecialchars($anggotaEmail); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-telephone me-1"></i>No. HP</div>
                            <div class="info-value"><?php echo htmlspecialchars($anggotaHp); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-geo-alt me-1"></i>Alamat</div>
                            <div class="info-value"><?php echo htmlspecialchars($anggotaAlamat); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Informasi Peminjaman -->
                <div class="section-card">
                    <div class="section-header">
                        <h3
                            style="font-size: 1rem; font-weight: 600; margin: 0; color: var(--text-primary); display: flex; align-items: center; gap: 8px;">
                            <i class="bi bi-receipt" style="color: var(--accent-color);"></i>
                            Informasi Peminjaman
                        </h3>
                    </div>
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-hash me-1"></i>No. Peminjaman</div>
                            <div class="info-value"><?php echo htmlspecialchars(vtext($p['no_peminjaman'] ?? '')); ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-circle-fill me-1"
                                    style="font-size: 0.5rem;"></i>Status</div>
                            <div class="info-value"><?php echo ucfirst($statusTampil); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-calendar-plus me-1"></i>Tanggal Pinjam</div>
                            <div class="info-value"><?php echo htmlspecialchars(vtext($p['tanggal_pinjam'] ?? '')); ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-calendar-check me-1"></i>Tanggal Kembali</div>
                            <div class="info-value"><?php echo htmlspecialchars(vtext($p['tanggal_kembali'] ?? '')); ?>
                            </div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-alarm me-1"></i>Deadline Status</div>
                            <div class="info-value"><?php echo htmlspecialchars(vtext($deadlineText)); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-books me-1"></i>Total Buku</div>
                            <div class="info-value"><?php echo (int)$totalBuku; ?> buku</div>
                        </div>
                    </div>
                </div>

                <!-- Detail Buku -->
                <div class="section-card">
                    <div class="section-header">
                        <h3
                            style="font-size: 1rem; font-weight: 600; margin: 0; color: var(--text-primary); display: flex; align-items: center; gap: 8px;">
                            <i class="bi bi-book-fill" style="color: var(--accent-color);"></i>
                            Daftar Buku
                        </h3>
                        <span
                            style="font-size: 0.875rem; color: var(--text-secondary);"><?php echo (int)count($details); ?>
                            item</span>
                    </div>
                    <?php if (empty($details)): ?>
                        <p style="text-align: center; color: var(--text-secondary); padding: 40px 0;">Tidak ada detail buku
                        </p>
                    <?php else: ?>
                        <div class="detail-list">
                            <?php $no = 1;
                            foreach ($details as $d): ?>
                                <div class="detail-item">
                                    <div class="detail-number"><?php echo $no++; ?>.</div>
                                    <div class="detail-content">
                                        <div class="detail-title"><?php echo htmlspecialchars(vtext($d['judul'] ?? '')); ?>
                                        </div>
                                        <div class="detail-meta">
                                            <?php if (!empty($d['penulis'])): ?>
                                                <div class="detail-meta-item">
                                                    <span class="detail-meta-label">Penulis:</span>
                                                    <span
                                                        class="detail-meta-value"><?php echo htmlspecialchars(vtext($d['penulis'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($d['isbn'])): ?>
                                                <div class="detail-meta-item">
                                                    <span class="detail-meta-label">ISBN:</span>
                                                    <span
                                                        class="detail-meta-value"><?php echo htmlspecialchars(vtext($d['isbn'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($d['tahun_terbit'])): ?>
                                                <div class="detail-meta-item">
                                                    <span class="detail-meta-label">Tahun Terbit:</span>
                                                    <span
                                                        class="detail-meta-value"><?php echo htmlspecialchars(vtext($d['tahun_terbit'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($d['nama_kategori'])): ?>
                                                <div class="detail-meta-item">
                                                    <span class="detail-meta-label">Kategori:</span>
                                                    <span
                                                        class="detail-meta-value"><?php echo htmlspecialchars(vtext($d['nama_kategori'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($d['nama_penerbit'])): ?>
                                                <div class="detail-meta-item">
                                                    <span class="detail-meta-label">Penerbit:</span>
                                                    <span
                                                        class="detail-meta-value"><?php echo htmlspecialchars(vtext($d['nama_penerbit'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($d['keterangan'])): ?>
                                                <div class="detail-meta-item" style="grid-column: 1 / -1;">
                                                    <span class="detail-meta-label">Catatan:</span>
                                                    <span
                                                        class="detail-meta-value"><?php echo htmlspecialchars(vtext($d['keterangan'])); ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="detail-qty">×<?php echo (int)$d['jumlah']; ?></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const toggle = document.getElementById('sidebarToggle');
        if (toggle) {
            toggle.addEventListener('click', function() {
                document.getElementById('sidebar').classList.toggle('show');
            });
        }
    </script>
</body>

</html>