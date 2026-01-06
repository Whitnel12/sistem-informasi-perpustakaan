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

// Fetch data peminjaman yang belum selesai (aktif / terlambat)
$items = [];
try {
    $pkBuku = buku_pk_col($mysqli);
    $hasNamaLengkap = table_has_column($mysqli, 'users', 'nama_lengkap');
    $selNama = $hasNamaLengkap ? 'u.nama_lengkap' : 'u.username';

    $sql = "SELECT 
            p.id,
            p.no_peminjaman,
            p.tanggal_pinjam,
            p.tanggal_kembali,
            $selNama AS anggota,
            COALESCE(GROUP_CONCAT(DISTINCT b.judul ORDER BY b.judul SEPARATOR ', '), '-') AS buku_list,
            COALESCE(SUM(d.jumlah), 0) AS total_buku,
            CASE
                WHEN p.status = 'selesai' THEN 'selesai'
                WHEN p.status = 'terlambat' OR CURDATE() > p.tanggal_kembali THEN 'terlambat'
                ELSE 'aktif'
            END AS status_tampil
        FROM peminjaman p
        LEFT JOIN users u ON p.id_anggota = u.id_user
        LEFT JOIN detail_peminjaman d ON d.id_peminjaman = p.id
        LEFT JOIN buku b ON d.id_buku = b.$pkBuku
        WHERE p.status <> 'selesai'
        GROUP BY p.id
        ORDER BY p.tanggal_pinjam DESC";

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

        /* Sidebar Styles (same as dashboard) */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: var(--sidebar-width);
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            color: white;
            transition: all 0.3s ease;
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

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            min-height: 100vh;
            background-color: #ffffff;
            transition: all 0.3s ease;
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

        .data-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            padding: 25px;
        }

        .btn-primary-custom {
            background: var(--primary-color);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.3s ease;
        }

        .btn-primary-custom:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(99, 102, 241, 0.3);
            color: white;
        }

        .table {
            margin-top: 20px;
        }

        .table thead {
            background: rgba(99, 102, 241, 0.1);
        }

        .table thead th {
            border: none;
            color: #1e293b;
            font-weight: 600;
            padding: 15px;
        }

        .table tbody td {
            padding: 15px;
            vertical-align: middle;
            border-color: #e5e7eb;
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

            .table {
                font-size: 0.85rem;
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
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </div>

            <div class="menu-section">
                <div class="menu-section-title">Transaksi</div>
                <div class="menu-item">
                    <a href="peminjaman.php" class="menu-link">
                        <i class="bi bi-arrow-up-circle"></i>
                        <span>Peminjaman</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="pengembalian.php" class="menu-link active">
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
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="page-title">
                    <i class="bi bi-arrow-down-circle me-2" style="color: var(--primary-color);"></i>
                    Data Pengembalian
                </h1>
                <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#confirmReturnModal">
                    <i class="bi bi-check2-circle me-1"></i>
                    Konfirmasi Pengembalian
                </button>
            </div>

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

            <div class="data-card">
                <div class="table-responsive">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Anggota</th>
                                <th>Buku</th>
                                <th>Tgl Pinjam</th>
                                <th>Batas Kembali</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($items)): ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">
                                        <i class="bi bi-inbox me-2"></i>
                                        Belum ada data pengembalian
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($items as $i => $row): ?>
                                    <tr>
                                        <td><?php echo $i + 1; ?></td>
                                        <td><?php echo htmlspecialchars($row['anggota'] ?? '-'); ?></td>
                                        <td>
                                            <?php echo htmlspecialchars($row['buku_list'] ?? '-'); ?>
                                            <?php if (!empty($row['total_buku'])): ?>
                                                <div class="text-muted" style="font-size:0.85rem;">Total: <?php echo (int)$row['total_buku']; ?> buku</div>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($row['tanggal_pinjam'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($row['tanggal_kembali'] ?? '-'); ?></td>
                                        <td>
                                            <?php
                                            $st = $row['status_tampil'] ?? 'aktif';
                                            if ($st === 'terlambat') {
                                                echo '<span class="badge bg-danger">Terlambat</span>';
                                            } elseif ($st === 'selesai') {
                                                echo '<span class="badge bg-success">Selesai</span>';
                                            } else {
                                                echo '<span class="badge bg-warning text-dark">Aktif</span>';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-sm btn-success" data-bs-toggle="modal"
                                                data-bs-target="#confirmReturnModal"
                                                data-id="<?php echo (int)$row['id']; ?>"
                                                data-no="<?php echo htmlspecialchars($row['no_peminjaman'] ?? ''); ?>"
                                                data-anggota="<?php echo htmlspecialchars($row['anggota'] ?? ''); ?>">
                                                <i class="bi bi-check2"></i> Kembalikan
                                            </button>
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

    <!-- Confirm Return Modal -->
    <div class="modal fade" id="confirmReturnModal" tabindex="-1">
        <div class="modal-dialog">
            <form class="modal-content" method="POST" action="pengembalian_action.php">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-check2-circle me-2"
                            style="color: var(--primary-color);"></i>Konfirmasi Pengembalian</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="action" value="return">
                    <div class="mb-3">
                        <label class="form-label">ID Peminjaman</label>
                        <input type="number" min="1" name="id_peminjaman" id="returnId" class="form-control"
                            placeholder="Contoh: 123" required />
                        <div class="form-text" id="returnMeta"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Catatan (opsional)</label>
                        <textarea class="form-control" name="catatan" rows="3"
                            placeholder="Tambahkan catatan jika diperlukan"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary-custom">Konfirmasi</button>
                </div>
            </form>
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
            if (link.getAttribute('href') === currentPage || (currentPage === 'pengembalian.php' && link.textContent
                    .trim() === 'Pengembalian')) {
                link.classList.add('active');
            }
        });

        // Prefill modal ketika klik tombol "Kembalikan" pada tabel
        const confirmReturnModal = document.getElementById('confirmReturnModal');
        if (confirmReturnModal) {
            confirmReturnModal.addEventListener('show.bs.modal', function(event) {
                const button = event.relatedTarget;
                const inputId = document.getElementById('returnId');
                const meta = document.getElementById('returnMeta');

                if (!button || !inputId || !meta) return;

                const id = button.getAttribute('data-id') || '';
                const no = button.getAttribute('data-no') || '';
                const anggota = button.getAttribute('data-anggota') || '';

                if (id) {
                    inputId.value = id;
                } else {
                    inputId.value = '';
                }

                const parts = [];
                if (no) parts.push('No: ' + no);
                if (anggota) parts.push('Anggota: ' + anggota);
                meta.textContent = parts.length ? parts.join(' • ') : '';
            });
        }
    </script>
</body>

</html>