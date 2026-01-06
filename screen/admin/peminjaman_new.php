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

function table_exists(mysqli $mysqli, string $table): bool
{
    $tableEsc = $mysqli->real_escape_string($table);
    $res = $mysqli->query("SHOW TABLES LIKE '$tableEsc'");
    return (bool)($res && $res->num_rows > 0);
}

function get_table_columns(mysqli $mysqli, string $table): array
{
    $cols = [];
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $res = $mysqli->query("SHOW COLUMNS FROM $tableEsc");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[] = $row['Field'];
        }
    }
    return $cols;
}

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

function rebuild_peminjaman_schema(mysqli $mysqli): void
{
    $requiredPeminjaman = ['id', 'no_peminjaman', 'tanggal_pinjam', 'tanggal_kembali', 'id_anggota', 'status'];
    $requiredDetail = ['id_detail', 'id_peminjaman', 'id_buku', 'jumlah', 'keterangan'];

    $needRebuild = false;
    if (!table_exists($mysqli, 'peminjaman') || !table_exists($mysqli, 'detail_peminjaman')) {
        $needRebuild = true;
    } else {
        $colsP = get_table_columns($mysqli, 'peminjaman');
        $colsD = get_table_columns($mysqli, 'detail_peminjaman');
        sort($colsP);
        sort($colsD);
        $rp = $requiredPeminjaman;
        $rd = $requiredDetail;
        sort($rp);
        sort($rd);
        if ($colsP !== $rp || $colsD !== $rd) {
            $needRebuild = true;
        }
    }

    if (!$needRebuild) return;

    $ts = date('Ymd_His');
    $mysqli->query('SET FOREIGN_KEY_CHECKS=0');
    if (table_exists($mysqli, 'detail_peminjaman')) {
        @$mysqli->query("RENAME TABLE `detail_peminjaman` TO `detail_peminjaman_legacy_$ts`");
    }
    if (table_exists($mysqli, 'peminjaman')) {
        @$mysqli->query("RENAME TABLE `peminjaman` TO `peminjaman_legacy_$ts`");
    }

    $hasUsers = table_exists($mysqli, 'users');
    $hasBuku = table_exists($mysqli, 'buku');
    $pkBuku = buku_pk_col($mysqli);

    $fkUsersSql = $hasUsers ? ",\n    CONSTRAINT `peminjaman_fk_users` FOREIGN KEY (`id_anggota`) REFERENCES `users`(`id_user`) ON DELETE CASCADE ON UPDATE CASCADE" : '';
    $mysqli->query("CREATE TABLE IF NOT EXISTS `peminjaman` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `no_peminjaman` VARCHAR(50) NOT NULL,
        `tanggal_pinjam` DATE NOT NULL,
        `tanggal_kembali` DATE NOT NULL,
        `id_anggota` INT NOT NULL,
        `status` ENUM('aktif','selesai','terlambat') NOT NULL DEFAULT 'aktif',
        UNIQUE KEY `uk_no_peminjaman` (`no_peminjaman`)$fkUsersSql
    ) ENGINE=InnoDB");

    $fkBukuSql = '';
    if ($hasBuku) {
        $fkBukuSql = ",\n    CONSTRAINT `detail_fk_buku` FOREIGN KEY (`id_buku`) REFERENCES `buku`(`$pkBuku`) ON DELETE RESTRICT ON UPDATE CASCADE";
    }
    $mysqli->query("CREATE TABLE IF NOT EXISTS `detail_peminjaman` (
        `id_detail` INT AUTO_INCREMENT PRIMARY KEY,
        `id_peminjaman` INT NOT NULL,
        `id_buku` INT NOT NULL,
        `jumlah` INT NOT NULL DEFAULT 1,
        `keterangan` TEXT,
        KEY `idx_id_peminjaman` (`id_peminjaman`),
        KEY `idx_id_buku` (`id_buku`),
        CONSTRAINT `detail_fk_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman`(`id`) ON DELETE CASCADE ON UPDATE CASCADE$fkBukuSql
    ) ENGINE=InnoDB");

    $mysqli->query('SET FOREIGN_KEY_CHECKS=1');
}

// Rebuild schema sesuai spesifikasi (1 transaksi + 1 detail)
rebuild_peminjaman_schema($mysqli);

// Fetch anggota for dropdown - hanya yang aktif dan role user
$anggota = [];
$hasStatus = table_has_column($mysqli, 'users', 'status');
$hasNim = table_has_column($mysqli, 'users', 'nim');
$hasHp = table_has_column($mysqli, 'users', 'no_hp');
$hasAlamat = table_has_column($mysqli, 'users', 'alamat');

$selNim = $hasNim ? 'nim' : "'' AS nim";
$selHp = $hasHp ? 'no_hp' : "'' AS no_hp";
$selAlamat = $hasAlamat ? 'alamat' : "'' AS alamat";

$whereStatus = $hasStatus ? " AND status='aktif'" : '';

$qa = $mysqli->query("SELECT id_user, username, nama_lengkap, $selNim, $selHp, $selAlamat FROM users WHERE role='user'$whereStatus ORDER BY nama_lengkap ASC");
if ($qa) {
    $anggota = $qa->fetch_all(MYSQLI_ASSOC);
}

// Debug: Check if anggota data exists
if (empty($anggota)) {
    // If no users found, try without status filter
    $qa = $mysqli->query("SELECT id_user, username, nama_lengkap, $selNim, $selHp, $selAlamat FROM users WHERE role='user' ORDER BY nama_lengkap ASC");
    if ($qa) $anggota = $qa->fetch_all(MYSQLI_ASSOC);
}

// Fetch buku for dropdown
$buku = [];
// Detect PK column
$pk_buku = 'id';
$res_pk = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
if ($res_pk && $res_pk->num_rows == 0) $pk_buku = 'id_buku';

$hasIsbn = table_has_column($mysqli, 'buku', 'isbn');
$hasPenulis = table_has_column($mysqli, 'buku', 'penulis');
$selIsbn = $hasIsbn ? 'isbn' : "'' AS isbn";
$selPenulis = $hasPenulis ? 'penulis' : "'' AS penulis";

$qb = $mysqli->query("SELECT $pk_buku as id, judul, $selIsbn, $selPenulis, jumlah FROM buku WHERE jumlah > 0 ORDER BY judul ASC");
if ($qb) $buku = $qb->fetch_all(MYSQLI_ASSOC);

// Fetch peminjaman dengan detail - hanya yang belum selesai
$peminjaman_list = [];
$selNimJoin = $hasNim ? 'u.nim' : "'' AS nim";

$qp = $mysqli->query("SELECT p.*, u.nama_lengkap as nama_anggota, $selNimJoin,
    (SELECT COUNT(*) FROM detail_peminjaman dp WHERE dp.id_peminjaman = p.id) as jumlah_buku,
    (SELECT COALESCE(SUM(dp.jumlah), 0) FROM detail_peminjaman dp WHERE dp.id_peminjaman = p.id) as total_buku
    FROM peminjaman p
    LEFT JOIN users u ON p.id_anggota = u.id_user
    WHERE p.status != 'selesai' OR p.status IS NULL
    ORDER BY p.id DESC");
if ($qp) $peminjaman_list = $qp->fetch_all(MYSQLI_ASSOC);
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Peminjaman Buku - Sistem Informasi Perpustakaan</title>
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
            background: var(--primary-color);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-primary-custom:disabled,
        .btn-primary-custom.disabled {
            opacity: 0.65;
            cursor: not-allowed;
            transform: none;
        }

        .btn-primary-custom:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            color: white;
        }

        .btn-primary-custom:disabled:hover,
        .btn-primary-custom.disabled:hover {
            background: var(--primary-color);
            transform: none;
            color: white;
        }

        .data-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 25px;
        }

        .badge-status {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .badge-aktif {
            background: #dcfce7;
            color: #166534;
        }

        .badge-selesai {
            background: #dbeafe;
            color: #1e40af;
        }

        .badge-terlambat {
            background: #fee2e2;
            color: #991b1b;
        }

        /* Buku Items Styling */
        .buku-item {
            background: #f8f9fa;
            border: 2px dashed #dee2e6;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            position: relative;
            transition: all 0.3s;
        }

        .buku-item:hover {
            border-color: var(--primary-color);
            background: #f0f1ff;
        }

        .buku-item-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 1px solid #dee2e6;
        }

        .buku-item-title {
            font-weight: 600;
            color: #1e293b;
            font-size: 0.95rem;
        }

        .btn-remove-buku {
            background: #fee2e2;
            color: #991b1b;
            border: none;
            width: 32px;
            height: 32px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .btn-remove-buku:hover {
            background: #fecaca;
            transform: scale(1.1);
        }

        .btn-add-buku {
            background: #dcfce7;
            color: #166534;
            border: 2px dashed #86efac;
            padding: 12px;
            border-radius: 10px;
            width: 100%;
            font-weight: 600;
            transition: all 0.3s;
        }

        .btn-add-buku:hover {
            background: #bbf7d0;
            border-color: #4ade80;
        }

        .detail-badge {
            background: #eff6ff;
            color: #1e40af;
            padding: 4px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .btn-action {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            margin: 0 2px;
        }

        .btn-view {
            background: rgba(99, 102, 241, 0.1);
            color: var(--primary-color);
            border: 1px solid rgba(99, 102, 241, 0.3);
        }

        .btn-view:hover {
            background: var(--primary-color);
            color: white;
        }

        .btn-delete {
            background: rgba(239, 68, 68, 0.1);
            color: #dc2626;
            border: 1px solid rgba(239, 68, 68, 0.3);
            cursor: pointer;
        }

        .btn-delete:hover {
            background: #dc2626;
            color: white;
        }

        .btn-finish {
            background: rgba(34, 197, 94, 0.1);
            color: #16a34a;
            border: 1px solid rgba(34, 197, 94, 0.3);
        }

        .btn-finish:hover {
            background: #16a34a;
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
        }

        /* Ensure modal is above backdrop (prevents "only dark" issue) */
        :root {
            --bs-backdrop-zindex: 1990;
            --bs-modal-zindex: 2000;
        }

        .modal {
            z-index: var(--bs-modal-zindex);
        }

        .modal-backdrop {
            z-index: var(--bs-backdrop-zindex);
        }

        /* Fallback if Bootstrap styles get overridden */
        .modal.show {
            display: block;
            visibility: visible;
        }

        .modal.show .modal-dialog {
            z-index: calc(var(--bs-modal-zindex) + 1);
        }
    </style>
</head>

<body>
    <!-- Sidebar -->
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
                    <a href="peminjaman.php" class="menu-link active">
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

    <!-- Main Content -->
    <div class="main-content">
        <!-- Top Navbar -->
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
                <a href="../../auth/login.php" class="btn btn-sm btn-outline-danger" style="margin-left: 10px;">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </div>
        </div>

        <div class="content-area">
            <div class="page-header">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <h2 style="color: #1e293b; margin: 0;">
                            <i class="bi bi-arrow-up-circle me-2" style="color: var(--primary-color);"></i>
                            Peminjaman Buku
                        </h2>
                        <p class="text-muted mb-0 mt-1">Kelola transaksi peminjaman buku perpustakaan</p>
                    </div>
                    <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#addPeminjamanModal">
                        <i class="bi bi-plus-circle me-2"></i>Tambah Peminjaman
                    </button>
                </div>
            </div>

            <?php if (!empty($success)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="bi bi-check-circle-fill me-2"></i><?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="data-card">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead style="background: rgba(99,102,241,0.1);">
                            <tr>
                                <th>No</th>
                                <th>No. Peminjaman</th>
                                <th>Tanggal Pinjam</th>
                                <th>Tanggal Kembali</th>
                                <th>Anggota</th>
                                <th>Jumlah Buku</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($peminjaman_list)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        <i class="bi bi-inbox me-2"></i>Belum ada data peminjaman
                                    </td>
                                </tr>
                                <?php else: foreach ($peminjaman_list as $idx => $p): ?>
                                    <tr>
                                        <td><?php echo $idx + 1; ?></td>
                                        <td><strong><?php echo htmlspecialchars($p['no_peminjaman']); ?></strong></td>
                                        <td><?php echo date('d/m/Y', strtotime($p['tanggal_pinjam'])); ?></td>
                                        <td><?php echo date('d/m/Y', strtotime($p['tanggal_kembali'])); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($p['nama_anggota']); ?>
                                            <?php if ($p['nim']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars($p['nim']); ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <span class="detail-badge">
                                                <i class="bi bi-book me-1"></i><?php echo (int)$p['total_buku']; ?> buku
                                            </span>
                                        </td>
                                        <td>
                                            <div class="d-flex gap-1">
                                                <a class="btn btn-action btn-view" title="Lihat Detail"
                                                    href="peminjaman_detail.php?id=<?php echo (int)$p['id']; ?>">
                                                    <i class="bi bi-eye"></i>
                                                </a>
                                                <form method="POST" action="peminjaman_action_new.php"
                                                    style="display: inline-block; margin: 0;">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?php echo (int)$p['id']; ?>">
                                                    <button type="submit" class="btn btn-action btn-delete"
                                                        title="Hapus Peminjaman"
                                                        onclick="return confirm('Yakin ingin menghapus peminjaman ini? Stok buku akan dikembalikan.')">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                            <?php endforeach;
                            endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Tambah Peminjaman -->
    <div class="modal fade" id="addPeminjamanModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content">
                <div class="modal-header"
                    style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%); color: white;">
                    <h5 class="modal-title">
                        <i class="bi bi-plus-circle me-2"></i>Tambah Peminjaman
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="peminjaman_action_new.php" id="formAddPeminjaman">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-body" style="background: #f8f9fa;">
                        <!-- Form Anggota -->
                        <div class="card"
                            style="border-radius: 12px; border: none; box-shadow: 0 2px 8px rgba(0,0,0,0.08); margin-bottom: 20px;">
                            <div class="card-header"
                                style="background: white; border-bottom: 2px solid #e5e7eb; border-radius: 12px 12px 0 0;">
                                <h6 class="mb-0" style="color: #1e293b; font-weight: 600;">
                                    <i class="bi bi-person me-2" style="color: var(--primary-color);"></i>Informasi
                                    Peminjaman
                                </h6>
                            </div>
                            <div class="card-body" style="background: white;">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label fw-bold">Pilih Anggota <span
                                                class="text-danger">*</span></label>
                                        <select name="id_anggota" id="selectAnggota" class="form-select form-select-lg"
                                            required onchange="showAnggotaInfo()">
                                            <option value="">-- Pilih Anggota Peminjam --</option>
                                            <?php if (empty($anggota)): ?>
                                                <option value="" disabled>Tidak ada anggota aktif tersedia</option>
                                            <?php else: ?>
                                                <?php foreach ($anggota as $a): ?>
                                                    <option value="<?php echo $a['id_user']; ?>"
                                                        data-nama="<?php echo htmlspecialchars($a['nama_lengkap']); ?>"
                                                        data-nim="<?php echo htmlspecialchars($a['nim'] ?? ''); ?>"
                                                        data-hp="<?php echo htmlspecialchars($a['no_hp'] ?? ''); ?>"
                                                        data-alamat="<?php echo htmlspecialchars($a['alamat'] ?? ''); ?>">
                                                        <?php echo htmlspecialchars($a['nama_lengkap']); ?>
                                                        <?php if ($a['nim']): ?>
                                                            - NIM: <?php echo htmlspecialchars($a['nim']); ?>
                                                        <?php endif; ?>
                                                        <?php if ($a['username']): ?>
                                                            (@<?php echo htmlspecialchars($a['username']); ?>)
                                                        <?php endif; ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </select>
                                        <small class="text-muted">
                                            <i class="bi bi-info-circle me-1"></i>Pilih anggota yang akan meminjam buku
                                        </small>
                                    </div>

                                    <!-- Info Anggota Terpilih -->
                                    <div class="col-md-12" id="anggotaInfoBox" style="display: none;">
                                        <div class="alert alert-info mb-0"
                                            style="border-radius: 10px; background: #e0f2fe; border: 1px solid #7dd3fc;">
                                            <div class="d-flex align-items-start">
                                                <i class="bi bi-person-circle"
                                                    style="font-size: 2.5rem; color: #0284c7; margin-right: 15px;"></i>
                                                <div class="flex-grow-1">
                                                    <h6 class="mb-2" style="color: #0c4a6e; font-weight: 600;">
                                                        <i class="bi bi-check-circle-fill me-2"></i>Anggota Terpilih
                                                    </h6>
                                                    <div class="row g-2">
                                                        <div class="col-md-6">
                                                            <small class="text-muted d-block">Nama Lengkap</small>
                                                            <strong id="infoNama" style="color: #0c4a6e;">-</strong>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <small class="text-muted d-block">NIM</small>
                                                            <strong id="infoNim" style="color: #0c4a6e;">-</strong>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <small class="text-muted d-block">No. HP</small>
                                                            <strong id="infoHp" style="color: #0c4a6e;">-</strong>
                                                        </div>
                                                        <div class="col-md-6">
                                                            <small class="text-muted d-block">Alamat</small>
                                                            <strong id="infoAlamat" style="color: #0c4a6e;">-</strong>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Tanggal Pinjam <span
                                                    class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i class="bi bi-calendar3"></i></span>
                                                <input type="date" name="tanggal_pinjam" id="tanggalPinjam"
                                                    class="form-control" value="<?php echo date('Y-m-d'); ?>" required
                                                    onchange="updateTanggalKembali()">
                                            </div>
                                            <small class="text-muted">Tanggal buku mulai dipinjam</small>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold">Tanggal Kembali <span
                                                    class="text-danger">*</span></label>
                                            <div class="input-group">
                                                <span class="input-group-text"><i
                                                        class="bi bi-calendar-check"></i></span>
                                                <input type="date" name="tanggal_kembali" id="tanggalKembali"
                                                    class="form-control"
                                                    value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>" required>
                                            </div>
                                            <small class="text-muted">Batas waktu pengembalian buku</small>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Daftar Buku -->
                            <div class="card"
                                style="border-radius: 12px; border: none; box-shadow: 0 2px 8px rgba(0,0,0,0.08);">
                                <div class="card-header"
                                    style="background: white; border-bottom: 2px solid #e5e7eb; border-radius: 12px 12px 0 0;">
                                    <h6 class="mb-0" style="color: #1e293b; font-weight: 600;">
                                        <i class="bi bi-book me-2" style="color: var(--primary-color);"></i>Daftar Buku
                                        yang
                                        Dipinjam
                                    </h6>
                                </div>
                                <div class="card-body" style="background: white;" id="bukuContainer">
                                    <!-- Buku items will be added here -->
                                </div>
                                <div class="card-footer" style="background: #f8f9fa; border-top: 2px solid #e5e7eb;">
                                    <button type="button" class="btn-add-buku" onclick="addBukuItem()">
                                        <i class="bi bi-plus-circle me-2"></i>Tambah Buku
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer" style="background: #f8f9fa;">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                            <button type="submit" class="btn btn-primary-custom" id="btnSubmitPeminjaman">
                                <i class="bi bi-save me-2"></i>Simpan Peminjaman
                            </button>
                        </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal View Detail -->
    <div class="modal fade" id="detailModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header"
                    style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
                    <h5 class="modal-title"><i class="bi bi-eye me-2"></i>Detail Peminjaman</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="detailContent">
                    <div class="text-center py-5">
                        <div class="spinner-border text-primary" role="status"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let bukuCounter = 0;
        const bukuData = <?php echo json_encode($buku); ?>;

        // Fungsi untuk menampilkan info anggota yang dipilih
        function showAnggotaInfo() {
            const select = document.getElementById('selectAnggota');
            const infoBox = document.getElementById('anggotaInfoBox');

            if (select && select.value) {
                const option = select.options[select.selectedIndex];
                const nama = option.dataset.nama || '-';
                const nim = option.dataset.nim || '-';
                const hp = option.dataset.hp || '-';
                const alamat = option.dataset.alamat || '-';

                document.getElementById('infoNama').textContent = nama;
                document.getElementById('infoNim').textContent = nim;
                document.getElementById('infoHp').textContent = hp;
                document.getElementById('infoAlamat').textContent = alamat;

                infoBox.style.display = 'block';
            } else if (infoBox) {
                infoBox.style.display = 'none';
            }
        }

        // Fungsi untuk update tanggal kembali otomatis (7 hari dari tanggal pinjam)
        function updateTanggalKembali() {
            const tanggalPinjam = document.getElementById('tanggalPinjam');
            const tanggalKembali = document.getElementById('tanggalKembali');
            if (tanggalPinjam && tanggalPinjam.value && tanggalKembali) {
                const date = new Date(tanggalPinjam.value);
                date.setDate(date.getDate() + 7);
                const year = date.getFullYear();
                const month = String(date.getMonth() + 1).padStart(2, '0');
                const day = String(date.getDate()).padStart(2, '0');
                tanggalKembali.value = `${year}-${month}-${day}`;
            }
        }

        function addBukuItem() {
            bukuCounter++;
            const container = document.getElementById('bukuContainer');
            const div = document.createElement('div');
            div.className = 'buku-item';
            div.id = `buku-item-${bukuCounter}`;

            let options = '<option value="">-- Pilih Buku --</option>';
            bukuData.forEach(b => {
                const penulis = b.penulis ? ` - ${b.penulis}` : '';
                const isbn = b.isbn ? ` | ISBN: ${b.isbn}` : '';
                options +=
                    `<option value="${b.id}" data-stok="${b.jumlah}" data-isbn="${b.isbn || ''}" data-penulis="${b.penulis || ''}">${b.judul}${penulis}${isbn} (Stok: ${b.jumlah})</option>`;
            });

            div.innerHTML = `
                <div class="buku-item-header">
                    <span class="buku-item-title"><i class="bi bi-book me-2"></i>Buku #${bukuCounter}</span>
                    <button type="button" class="btn-remove-buku" onclick="removeBukuItem(${bukuCounter})">
                        <i class="bi bi-trash"></i>
                    </button>
                </div>
                <div class="row g-3">
                    <div class="col-md-7">
                        <label class="form-label">Pilih Buku <span class="text-danger">*</span></label>
                        <select name="buku[${bukuCounter}][id_buku]" class="form-select buku-select" onchange="checkStok(this)" required>
                            ${options}
                        </select>
                        <small class="text-muted stok-info"></small>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Jumlah <span class="text-danger">*</span></label>
                        <input type="number" name="buku[${bukuCounter}][jumlah]" class="form-control jumlah-input" min="1" value="1" oninput="checkStok(this)" onchange="checkStok(this)" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="keterangan-toggle-${bukuCounter}" onchange="toggleKeterangan(${bukuCounter})">
                            <label class="form-check-label" for="keterangan-toggle-${bukuCounter}">Catatan</label>
                        </div>
                    </div>
                    <div class="col-12 d-none" id="keterangan-wrap-${bukuCounter}">
                        <label class="form-label">Keterangan</label>
                        <textarea name="buku[${bukuCounter}][keterangan]" class="form-control" rows="2" placeholder="Kondisi buku, catatan khusus, dll..."></textarea>
                    </div>
                </div>
            `;

            container.appendChild(div);

            // Refresh state tombol submit setelah item baru ditambahkan
            updateSubmitButtonState();
        }

        function removeBukuItem(id) {
            const item = document.getElementById(`buku-item-${id}`);
            if (item) item.remove();

            // Refresh state tombol submit setelah item dihapus
            updateSubmitButtonState();
        }

        function updateSubmitButtonState() {
            const submitBtn = document.getElementById('btnSubmitPeminjaman');
            if (!submitBtn) return;

            const ok = validateAggregateStok();
            submitBtn.disabled = !ok;
            submitBtn.setAttribute('aria-disabled', (!ok).toString());
            if (!ok) {
                submitBtn.title = 'Perbaiki jumlah/stok buku terlebih dahulu.';
            } else {
                submitBtn.removeAttribute('title');
            }
        }

        function toggleKeterangan(id) {
            const wrap = document.getElementById(`keterangan-wrap-${id}`);
            const checkbox = document.getElementById(`keterangan-toggle-${id}`);
            if (checkbox.checked) {
                wrap.classList.remove('d-none');
            } else {
                wrap.classList.add('d-none');
            }
        }

        function checkStok(el) {
            const item = el.closest('.buku-item');
            const select = item.querySelector('.buku-select');
            const jumlahInput = item.querySelector('.jumlah-input');
            const stokInfo = item.querySelector('.stok-info');

            const selectedOption = select.options[select.selectedIndex];
            if (selectedOption && selectedOption.value) {
                const stok = parseInt(selectedOption.dataset.stok);
                const jumlah = parseInt(jumlahInput.value) || 1;
                const isbn = selectedOption.dataset.isbn || '-';
                const penulis = selectedOption.dataset.penulis || '-';

                let infoText =
                    `<div style="margin-top: 5px;"><small><i class="bi bi-info-circle me-1"></i>Penulis: ${penulis} | ISBN: ${isbn}</small></div>`;

                if (jumlah > stok) {
                    stokInfo.innerHTML =
                        `<span class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Stok tidak cukup! Tersedia: ${stok}</span>` +
                        infoText;
                    jumlahInput.max = stok;
                } else {
                    stokInfo.innerHTML =
                        `<span class="text-success"><i class="bi bi-check-circle me-1"></i>Stok tersedia: ${stok}</span>` +
                        infoText;
                }
            } else {
                stokInfo.innerHTML = '';
            }

            // Cek total peminjaman jika buku yang sama dipilih di beberapa baris
            validateAggregateStok();
            updateSubmitButtonState();
        }

        function validateAggregateStok() {
            const items = Array.from(document.querySelectorAll('.buku-item'));
            const totals = new Map();
            const stocks = new Map();

            for (const item of items) {
                const select = item.querySelector('.buku-select');
                const jumlahInput = item.querySelector('.jumlah-input');
                if (!select || !jumlahInput) continue;

                const idBuku = (select.value || '').trim();
                if (!idBuku) continue;

                const selectedOption = select.options[select.selectedIndex];
                const stok = parseInt(selectedOption?.dataset?.stok || '0', 10) || 0;
                const jumlah = parseInt(jumlahInput.value || '0', 10) || 0;

                totals.set(idBuku, (totals.get(idBuku) || 0) + Math.max(0, jumlah));
                if (!stocks.has(idBuku)) {
                    stocks.set(idBuku, stok);
                }
            }

            let ok = true;
            for (const item of items) {
                const select = item.querySelector('.buku-select');
                const jumlahInput = item.querySelector('.jumlah-input');
                const stokInfo = item.querySelector('.stok-info');
                if (!select || !jumlahInput || !stokInfo) continue;

                const idBuku = (select.value || '').trim();
                if (!idBuku) {
                    jumlahInput.setCustomValidity('');
                    continue;
                }

                const totalDiminta = totals.get(idBuku) || 0;
                const stok = stocks.get(idBuku) || 0;

                if (stok <= 0) {
                    ok = false;
                    jumlahInput.setCustomValidity('Stok buku habis.');
                    stokInfo.innerHTML =
                        `<span class="text-danger"><i class="bi bi-x-circle me-1"></i>Stok habis. Buku tidak bisa dipinjam.</span>`;
                    continue;
                }

                if (totalDiminta > stok) {
                    ok = false;
                    jumlahInput.setCustomValidity('Total jumlah melebihi stok tersedia.');

                    // Tambahkan info total bila buku sama dipilih lebih dari sekali
                    const note =
                        `<div style="margin-top:4px;"><small class="text-danger"><i class="bi bi-exclamation-triangle me-1"></i>Total diminta: ${totalDiminta} (stok: ${stok}). Kurangi jumlah / hapus duplikat.</small></div>`;
                    if (!stokInfo.innerHTML.includes('Total diminta:')) {
                        stokInfo.innerHTML += note;
                    } else {
                        stokInfo.innerHTML = stokInfo.innerHTML.replace(/Total diminta:[^<]*/g,
                            `Total diminta: ${totalDiminta} (stok: ${stok}). Kurangi jumlah / hapus duplikat.`);
                    }
                } else {
                    jumlahInput.setCustomValidity('');
                }
            }

            return ok;
        }


        // Add first buku item on modal open
        document.getElementById('addPeminjamanModal').addEventListener('shown.bs.modal', function() {
            if (bukuCounter === 0) {
                addBukuItem();
            }

            // Saat modal dibuka, pastikan tombol submit sesuai kondisi validasi
            updateSubmitButtonState();
        });

        // Update tombol submit pada setiap perubahan input di form (safety net)
        const formPeminjamanEl = document.getElementById('formPeminjaman');
        if (formPeminjamanEl) {
            formPeminjamanEl.addEventListener('input', function(e) {
                if (e.target && (e.target.classList.contains('jumlah-input') || e.target.classList.contains(
                        'buku-select'))) {
                    updateSubmitButtonState();
                }
            });
            formPeminjamanEl.addEventListener('change', function(e) {
                if (e.target && (e.target.classList.contains('jumlah-input') || e.target.classList.contains(
                        'buku-select'))) {
                    updateSubmitButtonState();
                }
            });
        }

        // Validate form
        document.getElementById('formPeminjaman').addEventListener('submit', function(e) {
            const bukuItems = document.querySelectorAll('.buku-item');
            if (bukuItems.length === 0) {
                e.preventDefault();
                alert('Minimal harus ada 1 buku yang dipinjam!');
                return false;
            }

            // Pastikan minimal ada 1 buku yang benar-benar dipilih
            let hasSelectedBook = false;
            for (const item of bukuItems) {
                const select = item.querySelector('.buku-select');
                const jumlahInput = item.querySelector('.jumlah-input');

                if (!select) continue;

                // Trigger refresh info stok
                checkStok(select);

                const idBuku = (select.value || '').trim();
                const jumlah = parseInt(jumlahInput?.value || '0', 10) || 0;
                if (idBuku !== '' && jumlah > 0) {
                    hasSelectedBook = true;
                }
            }

            if (!hasSelectedBook) {
                e.preventDefault();
                alert('Pilih minimal 1 buku (jangan biarkan pilihan buku kosong).');
                return false;
            }

            // Blok submit jika total permintaan melebihi stok
            if (!validateAggregateStok()) {
                e.preventDefault();
                alert(
                    'Jumlah peminjaman melebihi stok yang tersedia. Silakan kurangi jumlah atau hapus buku duplikat.'
                );
                return false;
            }
        });

        // Sidebar Toggle for Mobile
        const sidebarToggleBtn = document.getElementById('sidebarToggle');
        const sidebarEl = document.getElementById('sidebar');
        if (sidebarToggleBtn && sidebarEl) {
            sidebarToggleBtn.addEventListener('click', function() {
                sidebarEl.classList.toggle('show');
            });

            // Close sidebar when clicking outside on mobile
            document.addEventListener('click', function(event) {
                if (window.innerWidth <= 768) {
                    if (!sidebarEl.contains(event.target) && !sidebarToggleBtn.contains(event.target)) {
                        sidebarEl.classList.remove('show');
                    }
                }
            });
        }

        // Set active menu item based on current page
        const currentPage = window.location.pathname.split('/').pop();
        document.querySelectorAll('.menu-link').forEach(link => {
            const href = link.getAttribute('href');
            if (!href) return;
            if (href === currentPage) {
                link.classList.add('active');
            }
            // Jika kita berada di peminjaman_new.php, tetap tandai menu peminjaman.php sebagai aktif
            if (currentPage === 'peminjaman_new.php' && href === 'peminjaman.php') {
                link.classList.add('active');
            }
        });
    </script>
</body>

</html>