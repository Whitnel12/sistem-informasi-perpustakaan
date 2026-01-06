<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Hitung total buku
$total_buku = 0;
$pk_buku = 'id';
$res_buku = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
if ($res_buku && $res_buku->num_rows == 0) $pk_buku = 'id_buku';
$q_buku = $mysqli->query("SELECT COUNT($pk_buku) as total FROM buku");
if ($q_buku && ($row = $q_buku->fetch_assoc())) $total_buku = (int)$row['total'];

// Hitung total anggota (users)
$total_anggota = 0;
$q_anggota = $mysqli->query("SELECT COUNT(id_user) as total FROM users");
if ($q_anggota && ($row = $q_anggota->fetch_assoc())) $total_anggota = (int)$row['total'];

// Hitung peminjaman aktif (belum selesai)
$total_peminjaman_aktif = 0;
$q_peminjaman_aktif = $mysqli->query("SELECT COUNT(*) AS total FROM peminjaman WHERE status != 'selesai' OR status IS NULL");
if ($q_peminjaman_aktif && ($row = $q_peminjaman_aktif->fetch_assoc())) {
    $total_peminjaman_aktif = (int)$row['total'];
}

// Hitung denda belum dibayar = peminjaman menunggak (telat) yang belum selesai
$total_denda_belum_dibayar = 0;
$q_denda_belum = $mysqli->query("SELECT COUNT(*) AS total FROM peminjaman WHERE (status != 'selesai' OR status IS NULL) AND (status = 'terlambat' OR CURDATE() > tanggal_kembali)");
if ($q_denda_belum && ($row = $q_denda_belum->fetch_assoc())) {
    $total_denda_belum_dibayar = (int)$row['total'];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Sistem Informasi Perpustakaan</title>

    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --accent-color: #0ea5e9;
            --sidebar-width: 260px;
            --border-color: #e2e8f0;
            --text-primary: #0f172a;
            --text-secondary: #64748b;
            --bg-subtle: #f8fafc;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', 'Inter', sans-serif;
            background-color: #ffffff;
            overflow-x: hidden;
            color: var(--text-primary);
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

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            background-color: #ffffff;
        }

        /* Top Navbar */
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

        /* Content Area */
        .content-area {
            padding: 30px;
        }

        .page-title {
            font-size: 1.75rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 25px;
        }

        .stats-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            border-left: 4px solid var(--primary-color);
            transition: transform 0.3s ease;
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.1);
        }

        .stats-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            background: rgba(99, 102, 241, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--primary-color);
            font-size: 1.5rem;
            margin-bottom: 15px;
        }

        .stats-number {
            font-size: 2rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 5px;
        }

        .stats-label {
            color: #64748b;
            font-size: 0.9rem;
        }

        /* Responsive */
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
    <!-- Sidebar -->
    <aside class="sidebar" id="sidebar">
        <div class="sidebar-header">
            <i class="bi bi-book-half"></i>
            <h4>SIP</h4>
        </div>

        <nav class="sidebar-menu">
            <div class="menu-item">
                <a href="dashboard.php" class="menu-link active">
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
                <a href="../../auth/logout.php" class="btn btn-sm btn-outline-danger" style="margin-left: 10px;">
                    <i class="bi bi-box-arrow-right"></i> Logout
                </a>
            </div>
        </div>

        <!-- Content Area -->
        <div class="content-area">
            <h1 class="page-title">
                <i class="bi bi-speedometer2 me-2" style="color: var(--primary-color);"></i>
                Dashboard
            </h1>

            <!-- Stats Cards -->
            <div class="row g-4 mb-4">
                <div class="col-md-3">
                    <div class="stats-card">
                        <div class="stats-icon">
                            <i class="bi bi-book"></i>
                        </div>
                        <div class="stats-number"><?php echo $total_buku; ?></div>
                        <div class="stats-label">Total Buku</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card">
                        <div class="stats-icon">
                            <i class="bi bi-people"></i>
                        </div>
                        <div class="stats-number"><?php echo $total_anggota; ?></div>
                        <div class="stats-label">Total Anggota</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card">
                        <div class="stats-icon">
                            <i class="bi bi-arrow-up-circle"></i>
                        </div>
                        <div class="stats-number"><?php echo $total_peminjaman_aktif; ?></div>
                        <div class="stats-label">Peminjaman Aktif</div>
                    </div>
                </div>
                <div class="col-md-3">
                    <div class="stats-card">
                        <div class="stats-icon">
                            <i class="bi bi-exclamation-triangle"></i>
                        </div>
                        <div class="stats-number"><?php echo $total_denda_belum_dibayar; ?></div>
                        <div class="stats-label">Denda Belum Dibayar</div>
                    </div>
                </div>
            </div>

            <!-- Additional Content -->
            <div class="row">
                <div class="col-12">
                    <div class="card" style="border-radius: 15px; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);">
                        <div class="card-body p-4">
                            <h5 class="card-title mb-3" style="color: #1e293b;">
                                <i class="bi bi-info-circle me-2" style="color: var(--primary-color);"></i>
                                Selamat Datang di Dashboard
                            </h5>
                            <p class="card-text text-muted">
                                Sistem Informasi Perpustakaan - Kelola semua aktivitas perpustakaan Anda dari sini.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <script>
        // Sidebar Toggle for Mobile
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('show');
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const toggle = document.getElementById('sidebarToggle');

            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            }
        });

        // Set active menu item based on current page
        const currentPage = window.location.pathname.split('/').pop();
        document.querySelectorAll('.menu-link').forEach(link => {
            if (link.getAttribute('href') === currentPage ||
                (currentPage === 'dashboard.php' && link.textContent.trim() === 'Dashboard')) {
                link.classList.add('active');
            }
        });
    </script>
</body>

</html>