<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// UI only placeholders
$success = isset($_GET['success']) ? $_GET['success'] : '';
$error = isset($_GET['error']) ? $_GET['error'] : '';
$fines = [];
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Denda - Sistem Informasi Perpustakaan</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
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

        /* Sidebar */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: var(--sidebar-width);
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: white;
            transition: all .3s ease;
            z-index: 1000;
            overflow-y: auto;
            box-shadow: 2px 0 10px rgba(0, 0, 0, .1)
        }

        .sidebar::-webkit-scrollbar {
            width: 6px
        }

        .sidebar::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, .1)
        }

        .sidebar::-webkit-scrollbar-thumb {
            background: rgba(255, 255, 255, .3);
            border-radius: 3px
        }

        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid rgba(255, 255, 255, .1);
            display: flex;
            align-items: center;
            gap: 12px
        }

        .sidebar-header i {
            font-size: 2rem;
            color: var(--primary-color)
        }

        .sidebar-header h4 {
            margin: 0;
            font-size: 1.1rem;
            font-weight: 600
        }

        .sidebar-menu {
            padding: 20px 0
        }

        .menu-item {
            margin: 5px 15px
        }

        .menu-link {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            color: rgba(255, 255, 255, .7);
            text-decoration: none;
            border-radius: 10px;
            transition: all .3s ease;
            gap: 12px
        }

        .menu-link:hover {
            background: rgba(255, 255, 255, .1);
            color: white
        }

        .menu-link.active {
            background: rgba(99, 102, 241, .2);
            color: var(--primary-color);
            border-left: 3px solid var(--primary-color)
        }

        .menu-link.active i {
            color: var(--primary-color)
        }

        .menu-link i {
            font-size: 1.2rem;
            width: 24px;
            text-align: center;
            transition: color .3s ease
        }

        .menu-link span {
            font-size: .95rem;
            font-weight: 500
        }

        .menu-section {
            margin-top: 25px;
            padding: 0 15px
        }

        .menu-section-title {
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            color: rgba(255, 255, 255, .5);
            margin-bottom: 10px;
            padding: 0 15px;
            font-weight: 600
        }

        /* Main */
        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            background-color: #ffffff;
            transition: all .3s ease
        }

        .top-navbar {
            background: white;
            padding: 15px 30px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            z-index: 100
        }

        .navbar-toggle {
            display: none;
            background: none;
            border: none;
            font-size: 1.5rem;
            color: #1e293b;
            cursor: pointer
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px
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
            font-weight: 600
        }

        .content-area {
            padding: 30px
        }

        .page-title {
            font-size: 1.75rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 25px
        }

        .data-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, .05);
            padding: 25px
        }

        .btn-primary-custom {
            background: var(--primary-color);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all .3s ease
        }

        .btn-primary-custom:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(99, 102, 241, .3);
            color: white
        }

        .table {
            margin-top: 20px
        }

        .table thead {
            background: rgba(99, 102, 241, .1)
        }

        .table thead th {
            border: none;
            color: #1e293b;
            font-weight: 600;
            padding: 15px
        }

        .table tbody td {
            padding: 15px;
            vertical-align: middle;
            border-color: #e5e7eb
        }

        @media (max-width:768px) {
            .sidebar {
                transform: translateX(-100%)
            }

            .sidebar.show {
                transform: translateX(0)
            }

            .main-content {
                margin-left: 0
            }

            .navbar-toggle {
                display: block
            }

            .table {
                font-size: .85rem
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
                <a href="dashboard.php" class="menu-link">
                    <i class="bi bi-speedometer2"></i><span>Dashboard</span>
                </a>
            </div>
            <div class="menu-section">
                <div class="menu-section-title">Transaksi</div>
                <div class="menu-item">
                    <a href="peminjaman.php" class="menu-link">
                        <i class="bi bi-arrow-up-circle"></i><span>Peminjaman</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="pengembalian.php" class="menu-link">
                        <i class="bi bi-arrow-down-circle"></i><span>Pengembalian</span>
                    </a>
                </div>
            </div>
            <div class="menu-section">
                <div class="menu-section-title">Master</div>
                <div class="menu-item"><a href="anggota.php" class="menu-link"><i
                            class="bi bi-people"></i><span>Anggota</span></a></div>
                <div class="menu-item"><a href="buku.php" class="menu-link"><i
                            class="bi bi-book"></i><span>Buku</span></a></div>
                <div class="menu-item"><a href="kategori.php" class="menu-link"><i
                            class="bi bi-tags"></i><span>Kategori</span></a></div>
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
            <button class="navbar-toggle" id="sidebarToggle"><i class="bi bi-list"></i></button>
            <div class="user-info">
                <div class="user-avatar"><?php echo strtoupper(substr($_SESSION['username'] ?? 'A', 0, 1)); ?></div>
                <div>
                    <div style="font-weight:600; color:#1e293b;">
                        <?php echo htmlspecialchars($_SESSION['username'] ?? 'Admin'); ?></div>
                    <div style="font-size:.85rem; color:#64748b;">Administrator</div>
                </div>
                <a href="../../auth/login.php" class="btn btn-sm btn-outline-danger" style="margin-left:10px;"><i
                        class="bi bi-box-arrow-right"></i> Logout</a>
            </div>
        </div>

        <!-- Content Area -->
        <div class="content-area">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="page-title">
                    <i class="bi bi-cash-coin me-2" style="color: var(--primary-color);"></i>
                    Data Denda
                </h1>
                <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#manageFineModal">
                    <i class="bi bi-plus-circle me-1"></i> Tambah/Proses Denda
                </button>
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
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Anggota</th>
                                <th>Buku</th>
                                <th>Hari Telat</th>
                                <th>Nominal</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($fines)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4"><i
                                            class="bi bi-inbox me-2"></i>Belum ada data denda</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($fines as $i => $fine): ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td><?php echo htmlspecialchars($fine['anggota'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($fine['buku'] ?? '-'); ?></td>
                                        <td><span
                                                class="badge bg-light text-dark"><?php echo intval($fine['hari_telat'] ?? 0); ?>
                                                hari</span></td>
                                        <td>Rp <?php echo number_format($fine['nominal'] ?? 0, 0, ',', '.'); ?></td>
                                        <td><?php echo !empty($fine['lunas']) ? '<span class="badge bg-success">Lunas</span>' : '<span class="badge bg-warning text-dark">Belum</span>'; ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-primary" data-bs-toggle="modal"
                                                data-bs-target="#manageFineModal"><i class="bi bi-pencil"></i> Proses</button>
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

    <!-- Manage Fine Modal (UI only) -->
    <div class="modal fade" id="manageFineModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-cash-coin me-2"
                            style="color: var(--primary-color);"></i>Tambah / Proses Denda</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">ID Peminjaman</label>
                        <input type="text" class="form-control" placeholder="Contoh: 123">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Hari Telat</label>
                        <input type="number" min="0" class="form-control" placeholder="Misal: 3">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nominal Denda</label>
                        <input type="number" min="0" class="form-control" placeholder="Contoh: 5000">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Status Pembayaran</label>
                        <select class="form-select">
                            <option value="0">Belum</option>
                            <option value="1">Lunas</option>
                        </select>
                    </div>
                    <div class="alert alert-info"><i class="bi bi-info-circle me-2"></i>Ini hanya UI. Integrasi aksi
                        akan ditambahkan kemudian.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary-custom" data-bs-dismiss="modal">Simpan</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Sidebar Toggle
        document.getElementById('sidebarToggle').addEventListener('click', function() {
            document.getElementById('sidebar').classList.toggle('show');
        });
        // Close on outside
        document.addEventListener('click', function(event) {
            const sidebar = document.getElementById('sidebar');
            const toggle = document.getElementById('sidebarToggle');
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(event.target) && !toggle.contains(event.target)) {
                    sidebar.classList.remove('show');
                }
            }
        });
        // Active menu
        const currentPage = window.location.pathname.split('/').pop();
        document.querySelectorAll('.menu-link').forEach(link => {
            if (link.getAttribute('href') === currentPage || (currentPage === 'denda.php' && link.textContent
                    .trim() === 'Denda')) {
                link.classList.add('active');
            }
        });
    </script>
</body>

</html>