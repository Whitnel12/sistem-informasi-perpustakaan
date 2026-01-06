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

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// Check if viewing detail for confirmation
$viewId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$detailData = null;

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

$pkBuku = buku_pk_col($mysqli);
$hasNamaLengkap = table_has_column($mysqli, 'users', 'nama_lengkap');
$hasNim = table_has_column($mysqli, 'users', 'nim');
$hasEmail = table_has_column($mysqli, 'users', 'email');
$hasHp = table_has_column($mysqli, 'users', 'no_hp');
$hasAlamat = table_has_column($mysqli, 'users', 'alamat');
$hasUsername = table_has_column($mysqli, 'users', 'username');

$selNama = $hasNamaLengkap ? 'u.nama_lengkap' : 'u.username';
$selUsername = $hasUsername ? 'u.username' : "''";
$selNim = $hasNim ? 'u.nim' : "''";
$selEmail = $hasEmail ? 'u.email' : "''";
$selHp = $hasHp ? 'u.no_hp' : "''";
$selAlamat = $hasAlamat ? 'u.alamat' : "''";

// Check columns for buku, kategori, penerbit
$hasIsbn = table_has_column($mysqli, 'buku', 'isbn');
$hasPenulis = table_has_column($mysqli, 'buku', 'penulis');
$hasTahunTerbit = table_has_column($mysqli, 'buku', 'tahun_terbit');
$hasNamaKategori = table_has_column($mysqli, 'kategori', 'nama_kategori');
$hasPenerbit = table_has_column($mysqli, 'penerbit', 'penerbit');
$hasNamaPenerbit = table_has_column($mysqli, 'penerbit', 'nama_penerbit');

$selIsbn = $hasIsbn ? 'b.isbn' : "''";
$selPenulis = $hasPenulis ? 'b.penulis' : "''";
$selTahunTerbit = $hasTahunTerbit ? 'b.tahun_terbit' : "''";
$selKategori = $hasNamaKategori ? 'k.nama_kategori' : "''";
// Cek penerbit atau nama_penerbit
$selPenerbit = $hasNamaPenerbit ? 'pen.nama_penerbit' : ($hasPenerbit ? 'pen.penerbit' : "''");

// If viewing detail for confirmation
if ($viewId > 0) {
    try {
        $stmt = $mysqli->prepare("SELECT 
            p.*,
            $selNama AS anggota_nama,
            $selUsername AS anggota_username,
            $selNim AS anggota_nim,
            $selEmail AS anggota_email,
            $selHp AS anggota_hp,
            $selAlamat AS anggota_alamat
        FROM peminjaman p
        LEFT JOIN users u ON p.id_anggota = u.id_user
        WHERE p.id = ?");
        $stmt->bind_param('i', $viewId);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $detailData = $result->fetch_assoc();

            // Fetch detail buku
            $stmt2 = $mysqli->prepare("SELECT 
                d.*,
                b.judul,
                $selIsbn AS isbn,
                $selPenulis AS penulis,
                $selTahunTerbit AS tahun_terbit,
                $selKategori AS nama_kategori,
                $selPenerbit AS nama_penerbit
            FROM detail_peminjaman d
            LEFT JOIN buku b ON d.id_buku = b.$pkBuku
            LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
            LEFT JOIN penerbit pen ON b.id_penerbit = pen.id_penerbit
            WHERE d.id_peminjaman = ?");
            $stmt2->bind_param('i', $viewId);
            $stmt2->execute();
            $detailBuku = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
            $detailData['detail_buku'] = $detailBuku;

            // Compute status
            $today = date('Y-m-d');
            $statusTampil = ($detailData['status'] ?? 'aktif');
            if ($statusTampil !== 'selesai' && $today > ($detailData['tanggal_kembali'] ?? $today)) {
                $statusTampil = 'menunggak';

                // Calculate denda
                $date1 = new DateTime($detailData['tanggal_kembali']);
                $date2 = new DateTime($today);
                $interval = $date1->diff($date2);
                $hari_terlambat = max(0, $interval->days);
                $denda_per_hari = 5000;
                $total_denda = $hari_terlambat * $denda_per_hari;

                $detailData['hari_terlambat'] = $hari_terlambat;
                $detailData['denda_per_hari'] = $denda_per_hari;
                $detailData['total_denda'] = $total_denda;
            }
            $detailData['status_tampil'] = $statusTampil;
        }
    } catch (Throwable $e) {
        $error = 'Gagal memuat detail peminjaman: ' . $e->getMessage();
    }
}

// Fetch all peminjaman for table
$items = [];
try {
    $sql = "SELECT 
            p.id,
            p.no_peminjaman,
            p.tanggal_pinjam,
            p.tanggal_kembali,
            $selNama AS anggota,
            COALESCE(SUM(d.jumlah), 0) AS total_buku,
            CASE
                WHEN p.status = 'selesai' THEN 'selesai'
                WHEN p.status = 'terlambat' OR CURDATE() > p.tanggal_kembali THEN 'menunggak'
                ELSE 'aktif'
            END AS status_tampil
        FROM peminjaman p
        LEFT JOIN users u ON p.id_anggota = u.id_user
        LEFT JOIN detail_peminjaman d ON d.id_peminjaman = p.id
        GROUP BY p.id
        ORDER BY 
            CASE WHEN p.status = 'selesai' THEN 2 ELSE 1 END,
            p.tanggal_pinjam DESC";

    $res = $mysqli->query($sql);
    if ($res) {
        $items = $res->fetch_all(MYSQLI_ASSOC);
    }
} catch (Throwable $e) {
    $error = $error ?: ('Gagal memuat data pengembalian: ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengembalian - Sistem Informasi Perpustakaan</title>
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

        .page-title {
            font-size: 1.75rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 30px;
            letter-spacing: -0.5px;
        }

        .data-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 24px;
        }

        /* Detail Form Styles */
        .detail-form-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            padding: 30px;
            margin-bottom: 30px;
        }

        .detail-header {
            border-bottom: 2px solid #e5e7eb;
            padding-bottom: 16px;
            margin-bottom: 24px;
        }

        .detail-header h2 {
            font-size: 1.5rem;
            font-weight: 700;
            color: #1e293b;
            margin: 0;
        }

        .section-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            transition: all 0.3s ease;
        }

        .section-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            border-color: var(--primary-color);
        }

        .section-header h3 {
            font-size: 1rem;
            font-weight: 600;
            margin: 0;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .section-header h3 i {
            color: var(--primary-color);
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 16px;
            margin-top: 20px;
        }

        .info-item {
            background: #f8fafc;
            padding: 12px 16px;
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .info-item:hover {
            background: #ffffff;
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(99, 102, 241, 0.15);
        }

        .info-label {
            font-size: 0.85rem;
            color: #64748b;
            font-weight: 600;
            margin-bottom: 6px;
        }

        .info-value {
            font-size: 0.95rem;
            color: #1e293b;
            font-weight: 500;
        }

        .detail-list {
            list-style: none;
            padding: 0;
            margin-top: 20px;
        }

        .detail-item {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            padding: 16px;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: all 0.3s ease;
        }

        .detail-item:hover {
            border-color: var(--primary-color);
            transform: translateX(4px);
            box-shadow: 0 2px 8px rgba(99, 102, 241, 0.1);
        }

        .detail-item-content {
            flex: 1;
        }

        .detail-item-title {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 6px;
            font-size: 0.95rem;
        }

        .detail-item-meta {
            font-size: 0.85rem;
            color: #64748b;
        }

        .qty-badge {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            color: white;
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 700;
            font-size: 0.9rem;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
        }

        .status-aktif {
            background: linear-gradient(135deg, #fef3c7 0%, #fde68a 100%);
            color: #92400e;
            border: 1px solid #fbbf24;
        }

        .status-terlambat {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border: 1px solid #ef4444;
        }

        .status-selesai {
            background: linear-gradient(135deg, #d1fae5 0%, #a7f3d0 100%);
            color: #065f46;
            border: 1px solid #10b981;
        }

        .status-menunggak {
            background: linear-gradient(135deg, #fee2e2 0%, #fecaca 100%);
            color: #991b1b;
            border: 1px solid #ef4444;
        }

        .btn-primary-custom {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(99, 102, 241, 0.25);
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(99, 102, 241, 0.35);
            color: white;
        }

        .btn-danger-custom {
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.25);
            text-decoration: none;
            display: inline-block;
        }

        .btn-danger-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 38, 38, 0.35);
            color: white;
        }

        .btn-outline-custom {
            background: transparent;
            border: 2px solid var(--primary-color);
            color: var(--primary-color);
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }

        .btn-outline-custom:hover {
            background: var(--primary-color);
            color: white;
        }

        /* Modal Styles - iPhone Style */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.6);
            backdrop-filter: blur(8px);
            z-index: 9998;
            opacity: 0;
            transition: opacity 0.3s ease;
        }

        .modal-overlay.show {
            display: block;
            opacity: 1;
            animation: fadeIn 0.3s ease;
        }

        .modal-denda {
            display: none;
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) scale(0.9);
            width: 90%;
            max-width: 600px;
            max-height: 85vh;
            background: white;
            border-radius: 24px;
            box-shadow: 0 24px 48px rgba(0, 0, 0, 0.3);
            z-index: 9999;
            overflow: hidden;
            opacity: 0;
            transition: all 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        .modal-denda.show {
            display: block;
            opacity: 1;
            transform: translate(-50%, -50%) scale(1);
        }

        .modal-header-custom {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            padding: 1.5rem 2rem;
            color: white;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .modal-header-custom h2 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .modal-close {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1.25rem;
        }

        .modal-close:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }

        .modal-body-custom {
            padding: 2rem;
            max-height: calc(85vh - 160px);
            overflow-y: auto;
        }

        .denda-info-box {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            border: 2px solid #fca5a5;
            border-radius: 16px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            position: relative;
            overflow: hidden;
        }

        .denda-info-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, #ef4444 0%, #dc2626 100%);
        }

        .denda-amount-large {
            font-size: 2.5rem;
            font-weight: 800;
            color: #dc2626;
            margin: 0.5rem 0;
            text-align: center;
        }

        .denda-details {
            text-align: center;
            color: #991b1b;
            font-size: 0.875rem;
            margin-top: 0.5rem;
        }

        .form-group-modal {
            margin-bottom: 1.25rem;
        }

        .form-label-modal {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.875rem;
        }

        .form-control-modal {
            width: 100%;
            padding: 0.875rem;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 0.875rem;
            transition: all 0.3s ease;
            font-family: inherit;
        }

        .form-control-modal:focus {
            outline: none;
            border-color: #ef4444;
            box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.1);
        }

        .modal-footer-custom {
            padding: 1.5rem 2rem;
            background: #f8fafc;
            display: flex;
            gap: 1rem;
            border-top: 1px solid #e2e8f0;
        }

        .btn-modal-cancel {
            flex: 1;
            background: white;
            border: 2px solid #e2e8f0;
            color: #64748b;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-modal-cancel:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
        }

        .btn-modal-confirm {
            flex: 2;
            background: linear-gradient(135deg, #dc2626 0%, #b91c1c 100%);
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.25);
        }

        .btn-modal-confirm:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 38, 38, 0.35);
        }

        /* Toast Notification - iPhone Style */
        .toast-notification {
            position: fixed;
            top: 20px;
            right: 20px;
            background: white;
            padding: 1rem 1.5rem;
            border-radius: 16px;
            box-shadow: 0 12px 32px rgba(0, 0, 0, 0.2);
            display: none;
            align-items: center;
            gap: 1rem;
            z-index: 10000;
            min-width: 300px;
            transform: translateX(400px);
            transition: transform 0.4s cubic-bezier(0.34, 1.56, 0.64, 1);
        }

        .toast-notification.show {
            display: flex;
            transform: translateX(0);
        }

        .toast-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            flex-shrink: 0;
        }

        .toast-icon.success {
            background: linear-gradient(135deg, #10b981 0%, #059669 100%);
            color: white;
        }

        .toast-icon.error {
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: white;
        }

        .toast-content {
            flex: 1;
        }

        .toast-title {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.25rem;
        }

        .toast-message {
            font-size: 0.875rem;
            color: #64748b;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
            }

            to {
                opacity: 1;
            }
        }

        @keyframes slideUp {
            from {
                transform: translateY(20px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Table Styles */
        .table {
            margin-top: 20px;
        }

        .table thead {
            background: linear-gradient(135deg, rgba(99, 102, 241, 0.1) 0%, rgba(79, 70, 229, 0.05) 100%);
        }

        .table thead th {
            border: none;
            color: #1e293b;
            font-weight: 600;
            padding: 15px;
            font-size: 0.9rem;
        }

        .table tbody td {
            padding: 15px;
            vertical-align: middle;
            border-color: #e5e7eb;
        }

        .table tbody tr:hover {
            background: #f8fafc;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn-sm-custom {
            padding: 6px 12px;
            font-size: 0.85rem;
            border-radius: 6px;
            font-weight: 600;
            transition: all 0.2s ease;
        }

        .btn-detail {
            background: rgba(99, 102, 241, 0.1);
            color: var(--primary-color);
            border: 1px solid rgba(99, 102, 241, 0.3);
        }

        .btn-detail:hover {
            background: var(--primary-color);
            color: white;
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

            .info-grid {
                grid-template-columns: 1fr;
            }

            .action-buttons {
                flex-direction: column;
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
                    <a href="peminjaman_new.php" class="menu-link">
                        <i class="bi bi-arrow-up-circle"></i>
                        <span>Peminjaman</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="pengembalian_new.php" class="menu-link active">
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
            <?php if (!empty($success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i>
                    <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i>
                    <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($detailData): ?>
                <!-- Detail Form View -->
                <div class="detail-form-card">
                    <div class="detail-header">
                        <h2><i class="bi bi-check2-circle me-2" style="color: var(--primary-color);"></i>Konfirmasi Pengembalian</h2>
                    </div>

                    <!-- Status & Actions -->
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="status-badge status-<?php echo htmlspecialchars($detailData['status_tampil']); ?>">
                            <i class="bi bi-<?php echo $detailData['status_tampil'] === 'selesai' ? 'check-circle' : ($detailData['status_tampil'] === 'menunggak' ? 'exclamation-triangle' : 'hourglass-split'); ?>"></i>
                            <?php echo ucfirst($detailData['status_tampil']); ?>
                        </span>
                        <div class="d-flex gap-2">
                            <a href="pengembalian_new.php" class="btn-outline-custom">
                                <i class="bi bi-arrow-left"></i> Kembali
                            </a>
                        </div>
                    </div>

                    <!-- Informasi Peminjam -->
                    <div class="section-card">
                        <div class="section-header">
                            <h3><i class="bi bi-person-circle"></i> Informasi Peminjam</h3>
                        </div>
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label"><i class="bi bi-person-fill me-1"></i>Nama Lengkap</div>
                                <div class="info-value"><?php echo htmlspecialchars($detailData['anggota_nama'] ?? '-'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="bi bi-card-heading me-1"></i>NIM</div>
                                <div class="info-value"><?php echo htmlspecialchars($detailData['anggota_nim'] ?? '-'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="bi bi-envelope me-1"></i>Email</div>
                                <div class="info-value"><?php echo htmlspecialchars($detailData['anggota_email'] ?? '-'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="bi bi-telephone me-1"></i>No. HP</div>
                                <div class="info-value"><?php echo htmlspecialchars($detailData['anggota_hp'] ?? '-'); ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- Informasi Peminjaman -->
                    <div class="section-card">
                        <div class="section-header">
                            <h3><i class="bi bi-calendar-check"></i> Informasi Peminjaman</h3>
                        </div>
                        <div class="info-grid">
                            <div class="info-item">
                                <div class="info-label"><i class="bi bi-hash me-1"></i>No. Peminjaman</div>
                                <div class="info-value"><?php echo htmlspecialchars($detailData['no_peminjaman'] ?? '-'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="bi bi-calendar-event me-1"></i>Tanggal Pinjam</div>
                                <div class="info-value"><?php echo htmlspecialchars($detailData['tanggal_pinjam'] ?? '-'); ?></div>
                            </div>
                            <div class="info-item">
                                <div class="info-label"><i class="bi bi-calendar-x me-1"></i>Batas Kembali</div>
                                <div class="info-value"><?php echo htmlspecialchars($detailData['tanggal_kembali'] ?? '-'); ?></div>
                            </div>
                        </div>
                    </div>

                    <!-- Daftar Buku -->
                    <div class="section-card">
                        <div class="section-header">
                            <h3><i class="bi bi-books"></i> Daftar Buku Dipinjam</h3>
                        </div>
                        <ul class="detail-list">
                            <?php if (!empty($detailData['detail_buku'])): ?>
                                <?php foreach ($detailData['detail_buku'] as $idx => $buku): ?>
                                    <li class="detail-item">
                                        <div class="detail-item-content">
                                            <div class="detail-item-title">
                                                <?php echo ($idx + 1) . '. ' . htmlspecialchars($buku['judul'] ?? 'N/A'); ?>
                                            </div>
                                            <div class="detail-item-meta">
                                                ISBN: <?php echo htmlspecialchars($buku['isbn'] ?? 'N/A'); ?> •
                                                Penulis: <?php echo htmlspecialchars($buku['penulis'] ?? 'N/A'); ?> •
                                                Penerbit: <?php echo htmlspecialchars($buku['nama_penerbit'] ?? 'N/A'); ?> (<?php echo htmlspecialchars($buku['tahun_terbit'] ?? 'N/A'); ?>)
                                            </div>
                                        </div>
                                        <span class="qty-badge">Qty: <?php echo (int)($buku['jumlah'] ?? 0); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <li class="text-muted">Tidak ada data buku</li>
                            <?php endif; ?>
                        </ul>
                    </div>

                    <!-- Confirmation Form -->
                    <?php if ($detailData['status'] !== 'selesai'): ?>
                        <?php
                        $isMenunggak = ($detailData['status_tampil'] === 'menunggak');
                        $btnText = $isMenunggak ? 'Bayar Denda' : 'Konfirmasi Pengembalian';
                        $btnIcon = $isMenunggak ? 'cash-coin' : 'check2-circle';
                        $btnClass = $isMenunggak ? 'btn-danger-custom' : 'btn-primary-custom';
                        ?>
                        <?php if ($isMenunggak): ?>
                            <div class="d-flex justify-content-end mt-4">
                                <button type="button" class="<?php echo $btnClass; ?>" onclick="openDendaModal()">
                                    <i class="bi bi-<?php echo $btnIcon; ?>"></i> <?php echo $btnText; ?>
                                </button>
                            </div>
                        <?php else: ?>
                            <form method="POST" action="peminjaman_action_new.php" onsubmit="return confirm('Yakin ingin menyelesaikan pengembalian ini?');">
                                <input type="hidden" name="action" value="finish">
                                <input type="hidden" name="id" value="<?php echo (int)$detailData['id']; ?>">
                                <div class="d-flex justify-content-end mt-4">
                                    <button type="submit" class="<?php echo $btnClass; ?>">
                                        <i class="bi bi-<?php echo $btnIcon; ?>"></i> <?php echo $btnText; ?>
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Table View -->
            <h1 class="page-title">
                <i class="bi bi-arrow-down-circle me-2" style="color: var(--primary-color);"></i>
                Data Pengembalian
            </h1>

            <div class="data-card">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>No. Peminjaman</th>
                                <th>Anggota</th>
                                <th>Tgl Pinjam</th>
                                <th>Batas Kembali</th>
                                <th>Total Buku</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-4">
                                        <i class="bi bi-inbox me-2"></i>
                                        Belum ada data pengembalian
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($items as $i => $row): ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td><?php echo htmlspecialchars($row['no_peminjaman'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($row['anggota'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($row['tanggal_pinjam'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($row['tanggal_kembali'] ?? '-'); ?></td>
                                        <td><?php echo (int)($row['total_buku'] ?? 0); ?> buku</td>
                                        <td>
                                            <?php
                                            $st = $row['status_tampil'] ?? 'aktif';
                                            $badgeClass = $st === 'selesai' ? 'badge bg-success' : ($st === 'menunggak' ? 'badge bg-danger' : 'badge bg-warning text-dark');
                                            echo '<span class="' . $badgeClass . '">' . ucfirst($st) . '</span>';
                                            ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="pengembalian_new.php?id=<?php echo (int)$row['id']; ?>" class="btn btn-sm btn-sm-custom btn-detail">
                                                    <i class="bi bi-eye"></i> Detail
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Bayar Denda -->
    <?php if ($viewId > 0 && isset($detailData) && ($detailData['status_tampil'] ?? '') === 'menunggak'): ?>
        <div class="modal-overlay" id="modalOverlay" onclick="closeDendaModal()"></div>
        <div class="modal-denda" id="modalDenda">
            <div class="modal-header-custom">
                <h2><i class="bi bi-cash-coin"></i> Pembayaran Denda</h2>
                <button class="modal-close" onclick="closeDendaModal()">
                    <i class="bi bi-x"></i>
                </button>
            </div>

            <div class="modal-body-custom">
                <div class="denda-info-box">
                    <div style="text-align: center; color: #991b1b; font-weight: 600; font-size: 0.875rem; text-transform: uppercase; margin-bottom: 0.5rem;">
                        <i class="bi bi-exclamation-triangle-fill"></i> Total Denda
                    </div>
                    <div class="denda-amount-large">
                        Rp <?php echo number_format($detailData['total_denda'] ?? 0, 0, ',', '.'); ?>
                    </div>
                    <div class="denda-details">
                        <i class="bi bi-info-circle"></i>
                        Keterlambatan: <?php echo $detailData['hari_terlambat'] ?? 0; ?> hari ×
                        Rp <?php echo number_format($detailData['denda_per_hari'] ?? 0, 0, ',', '.'); ?> per hari
                    </div>
                </div>

                <form id="formBayarDenda" method="POST" action="peminjaman_action_new.php">
                    <input type="hidden" name="action" value="finish">
                    <input type="hidden" name="id" value="<?php echo (int)$detailData['id']; ?>">
                    <input type="hidden" name="jumlah_denda" value="<?php echo $detailData['total_denda'] ?? 0; ?>">
                    <input type="hidden" name="hari_terlambat" value="<?php echo $detailData['hari_terlambat'] ?? 0; ?>">

                    <div class="form-group-modal">
                        <label class="form-label-modal" for="metode_pembayaran">
                            <i class="bi bi-credit-card"></i> Metode Pembayaran
                        </label>
                        <select class="form-control-modal" id="metode_pembayaran" name="metode_pembayaran" required>
                            <option value="">Pilih metode pembayaran</option>
                            <option value="tunai">💵 Tunai</option>
                            <option value="transfer">🏦 Transfer Bank</option>
                            <option value="e-wallet">📱 E-Wallet (GoPay, OVO, Dana)</option>
                            <option value="debit">💳 Kartu Debit</option>
                        </select>
                    </div>

                    <div class="form-group-modal">
                        <label class="form-label-modal" for="keterangan">
                            <i class="bi bi-chat-text"></i> Keterangan (Opsional)
                        </label>
                        <textarea class="form-control-modal" id="keterangan" name="keterangan" rows="3" placeholder="Tambahkan catatan pembayaran jika diperlukan..."></textarea>
                    </div>
                </form>
            </div>

            <div class="modal-footer-custom">
                <button type="button" class="btn-modal-cancel" onclick="closeDendaModal()">
                    Batal
                </button>
                <button type="button" class="btn-modal-confirm" onclick="submitDendaPayment()">
                    <i class="bi bi-check-circle"></i> Konfirmasi Pembayaran
                </button>
            </div>
        </div>
    <?php endif; ?>

    <!-- Toast Notification -->
    <div class="toast-notification" id="toastNotification">
        <div class="toast-icon success" id="toastIcon">
            <i class="bi bi-check-circle-fill"></i>
        </div>
        <div class="toast-content">
            <div class="toast-title" id="toastTitle">Berhasil!</div>
            <div class="toast-message" id="toastMessage">Pembayaran denda berhasil diproses</div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('show');
        });

        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const toggle = document.getElementById('sidebarToggle');
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            }
        });

        // Modal Functions
        function openDendaModal() {
            const overlay = document.getElementById('modalOverlay');
            const modal = document.getElementById('modalDenda');

            if (overlay && modal) {
                overlay.classList.add('show');
                modal.classList.add('show');
                document.body.style.overflow = 'hidden';
            }
        }

        function closeDendaModal() {
            const overlay = document.getElementById('modalOverlay');
            const modal = document.getElementById('modalDenda');

            if (overlay && modal) {
                overlay.classList.remove('show');
                modal.classList.remove('show');
                document.body.style.overflow = 'auto';
            }
        }

        function submitDendaPayment() {
            const form = document.getElementById('formBayarDenda');
            const metodePembayaran = document.getElementById('metode_pembayaran').value;

            if (!metodePembayaran) {
                showToast('Perhatian!', 'Silakan pilih metode pembayaran', 'error');
                return;
            }

            // Show loading toast
            showToast('Memproses...', 'Sedang memproses pembayaran denda', 'success');

            // Submit form
            setTimeout(() => {
                form.submit();
            }, 800);
        }

        function showToast(title, message, type = 'success') {
            const toast = document.getElementById('toastNotification');
            const toastIcon = document.getElementById('toastIcon');
            const toastTitle = document.getElementById('toastTitle');
            const toastMessage = document.getElementById('toastMessage');

            if (toast && toastIcon && toastTitle && toastMessage) {
                toastTitle.textContent = title;
                toastMessage.textContent = message;

                if (type === 'error') {
                    toastIcon.className = 'toast-icon error';
                    toastIcon.innerHTML = '<i class="bi bi-exclamation-circle-fill"></i>';
                } else {
                    toastIcon.className = 'toast-icon success';
                    toastIcon.innerHTML = '<i class="bi bi-check-circle-fill"></i>';
                }

                toast.classList.add('show');

                setTimeout(() => {
                    toast.classList.remove('show');
                }, 3000);
            }
        }

        // Close modal on ESC key
        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape') {
                closeDendaModal();
            }
        });
    </script>
</body>

</html>