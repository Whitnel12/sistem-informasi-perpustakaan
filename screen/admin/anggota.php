<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Auth guard: only admin
if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: ../../auth/login.php');
    exit;
}

$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';
// Fetch users (exclude admin accounts from member list)
$members = [];
if ($stmt = $mysqli->prepare("SELECT id_user, username, nama_lengkap, role, status, tanggal_input, nim, jkel, no_hp, alamat FROM users WHERE role <> 'admin' ORDER BY tanggal_input DESC, id_user DESC")) {
    if ($stmt->execute()) {
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $members[] = $row;
        }
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Anggota - Sistem Informasi Perpustakaan</title>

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

        /* Sidebar Styles */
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

        .btn-action {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 0.85rem;
            margin: 0 2px;
        }

        .btn-edit {
            background: rgba(99, 102, 241, 0.1);
            color: var(--primary-color);
            border: 1px solid rgba(99, 102, 241, 0.3);
        }

        .btn-edit:hover {
            background: var(--primary-color);
            color: white;
        }

        .btn-delete {
            background: rgba(239, 68, 68, 0.1);
            color: #ef4444;
            border: 1px solid rgba(239, 68, 68, 0.3);
        }

        .btn-delete:hover {
            background: #ef4444;
            color: white;
        }

        .btn-delete:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .alert {
            border-radius: 12px;
            border: none;
            margin-bottom: 20px;
        }

        .member-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1.1rem;
            margin-right: 12px;
            box-shadow: 0 2px 8px rgba(99, 102, 241, 0.3);
            flex-shrink: 0;
        }

        .member-info {
            display: flex;
            align-items: center;
        }

        .table tbody tr {
            transition: all 0.2s ease;
        }

        .table tbody tr:hover {
            background-color: rgba(99, 102, 241, 0.05);
            transform: scale(1.01);
        }

        .table tbody td {
            vertical-align: middle;
        }

        .badge-total {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
            padding: 10px 20px;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            box-shadow: 0 2px 10px rgba(99, 102, 241, 0.2);
        }

        /* iPhone-style modal (Detail) */
        .ios-modal .modal-content {
            border: none;
            border-radius: 24px;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.2);
            animation: iosSlideUp .35s ease both;
            overflow: hidden;
        }

        .ios-modal .modal-header {
            border: none;
            padding-top: 8px;
        }

        .ios-handle {
            width: 40px;
            height: 5px;
            border-radius: 3px;
            background: #e5e7eb;
            margin: 6px auto 8px;
        }

        .ios-modal .modal-body {
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
        }

        .modal-backdrop.show {
            backdrop-filter: blur(4px);
            background-color: rgba(15, 23, 42, 0.35);
        }

        @keyframes iosSlideUp {
            from {
                transform: translateY(16px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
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
                    <a href="pengembalian_new.php" class="menu-link">
                        <i class="bi bi-arrow-down-circle"></i>
                        <span>Pengembalian</span>
                    </a>
                </div>
            </div>

            <div class="menu-section">
                <div class="menu-section-title">Master</div>
                <div class="menu-item">
                    <a href="anggota.php" class="menu-link active">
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

        <!-- Content Area -->
        <div class="content-area">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h1 class="page-title mb-0">
                    <i class="bi bi-people me-2" style="color: var(--primary-color);"></i>
                    Data Anggota
                </h1>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge-total text-white">
                        <i class="bi bi-people-fill me-2"></i>
                        Total: <?php echo count($members); ?> Anggota
                    </span>
                    <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="bi bi-person-plus me-1"></i> Tambah Pengguna
                    </button>
                </div>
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
                                <th>Nama Lengkap</th>
                                <th>Username</th>
                                <th>Status</th>
                                <th>Tanggal Daftar</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($members)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        <i class="bi bi-inbox me-2"></i>
                                        Belum ada data anggota
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($members as $index => $member): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <div class="member-info">
                                                <div class="member-avatar">
                                                    <?php echo strtoupper(substr($member['nama_lengkap'] ?? $member['username'] ?? 'A', 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <strong style="color: #1e293b; display: block;">
                                                        <?php echo htmlspecialchars($member['nama_lengkap'] ?? '-'); ?>
                                                    </strong>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span style="color: #64748b;">
                                                <i class="bi bi-person me-1"></i>
                                                <?php echo htmlspecialchars($member['username'] ?? '-'); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php $st = $member['status'] ?? 'aktif'; ?>
                                            <span class="badge <?php echo $st === 'aktif' ? 'bg-success' : 'bg-secondary'; ?>">
                                                <?php echo htmlspecialchars($st); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php
                                            if (isset($member['tanggal_input'])) {
                                                $date = new DateTime($member['tanggal_input']);
                                                echo '<span class="badge bg-light text-dark">';
                                                echo '<i class="bi bi-calendar3 me-1"></i>';
                                                echo $date->format('d/m/Y');
                                                echo '</span>';
                                            } else {
                                                echo '-';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <button class="btn btn-action btn-edit" data-bs-toggle="modal"
                                                data-bs-target="#editUserModal" data-id="<?php echo (int)$member['id_user']; ?>"
                                                data-username="<?php echo htmlspecialchars($member['username']); ?>"
                                                data-nama="<?php echo htmlspecialchars($member['nama_lengkap']); ?>"
                                                data-status="<?php echo htmlspecialchars($member['status']); ?>"
                                                data-nim="<?php echo htmlspecialchars($member['nim'] ?? ''); ?>"
                                                data-jkel="<?php echo htmlspecialchars($member['jkel'] ?? ''); ?>"
                                                data-nohp="<?php echo htmlspecialchars($member['no_hp'] ?? ''); ?>"
                                                data-alamat="<?php echo htmlspecialchars($member['alamat'] ?? ''); ?>">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>
                                            <button class="btn btn-action btn-edit" data-bs-toggle="modal"
                                                data-bs-target="#detailUserModal"
                                                data-id="<?php echo (int)$member['id_user']; ?>"
                                                data-username="<?php echo htmlspecialchars($member['username'] ?? ''); ?>"
                                                data-nama="<?php echo htmlspecialchars($member['nama_lengkap'] ?? ''); ?>"
                                                data-role="<?php echo htmlspecialchars($member['role'] ?? 'user'); ?>"
                                                data-status="<?php echo htmlspecialchars($member['status'] ?? 'aktif'); ?>"
                                                data-tanggal="<?php echo htmlspecialchars($member['tanggal_input'] ?? ''); ?>"
                                                data-nim="<?php echo htmlspecialchars($member['nim'] ?? ''); ?>"
                                                data-jkel="<?php echo htmlspecialchars($member['jkel'] ?? ''); ?>"
                                                data-nohp="<?php echo htmlspecialchars($member['no_hp'] ?? ''); ?>"
                                                data-alamat="<?php echo htmlspecialchars($member['alamat'] ?? ''); ?>">
                                                <i class="bi bi-eye"></i> Detail
                                            </button>
                                            <?php if (($member['id_user'] ?? 0) != ($_SESSION['user_id'] ?? 0) && ($member['role'] ?? 'user') !== 'admin'): ?>
                                                <form action="anggota_action.php" method="post" style="display:inline"
                                                    onsubmit="return confirm('Yakin ingin menghapus pengguna ini?')">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?php echo (int)$member['id_user']; ?>">
                                                    <button class="btn btn-action btn-delete" type="submit">
                                                        <i class="bi bi-trash"></i> Hapus
                                                    </button>
                                                </form>
                                            <?php else: ?>
                                                <button class="btn btn-action btn-delete" disabled
                                                    title="Tidak dapat menghapus akun ini">
                                                    <i class="bi bi-trash"></i> Hapus
                                                </button>
                                            <?php endif; ?>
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

    <!-- Bootstrap 5 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-person-plus me-2"
                            style="color:var(--primary-color)"></i>Tambah Pengguna</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="anggota_action.php" method="post">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="add">
                        <div class="mb-3"><label class="form-label">Nama Lengkap</label><input type="text"
                                name="nama_lengkap" class="form-control" required></div>
                        <div class="mb-3"><label class="form-label">Username</label><input type="text" name="username"
                                class="form-control" required></div>
                        <div class="mb-3"><label class="form-label">Password</label><input type="password"
                                name="password" class="form-control" required></div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Status</label>
                                <select name="status" class="form-select">
                                    <option value="aktif">Aktif</option>
                                    <option value="nonaktif">Nonaktif</option>
                                </select>
                            </div>
                            <div class="col-md-6"><label class="form-label d-block">Jenis Kelamin</label>
                                <div class="btn-group" role="group">
                                    <input type="radio" class="btn-check" name="jkel" id="addJkP" value="pria"><label
                                        class="btn btn-outline-primary" for="addJkP">Pria</label>
                                    <input type="radio" class="btn-check" name="jkel" id="addJkW" value="wanita"><label
                                        class="btn btn-outline-primary" for="addJkW">Wanita</label>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3 mt-1">
                            <div class="col-md-6"><label class="form-label">NIM</label><input type="text" name="nim"
                                    class="form-control"></div>
                            <div class="col-md-6"><label class="form-label">No HP</label><input type="text" name="no_hp"
                                    class="form-control"></div>
                        </div>
                        <div class="mt-3"><label class="form-label">Alamat</label><textarea name="alamat"
                                class="form-control" rows="2"></textarea></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary-custom">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="bi bi-pencil me-2" style="color:var(--primary-color)"></i>Edit
                        Pengguna</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form action="anggota_action.php" method="post">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="edit">
                        <input type="hidden" name="id" id="editId">
                        <div class="mb-3"><label class="form-label">Nama Lengkap</label><input type="text"
                                name="nama_lengkap" id="editNama" class="form-control" required></div>
                        <div class="mb-3"><label class="form-label">Username</label><input type="text" id="editUsername"
                                class="form-control" disabled></div>
                        <div class="mb-3"><label class="form-label">Password Baru (opsional)</label><input
                                type="password" name="password" class="form-control"></div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="form-label">Status</label>
                                <select name="status" id="editStatus" class="form-select">
                                    <option value="aktif">Aktif</option>
                                    <option value="nonaktif">Nonaktif</option>
                                </select>
                            </div>
                            <div class="col-md-6"><label class="form-label d-block">Jenis Kelamin</label>
                                <div class="btn-group" role="group">
                                    <input type="radio" class="btn-check" name="jkel" id="editJkP" value="pria"><label
                                        class="btn btn-outline-primary" for="editJkP">Pria</label>
                                    <input type="radio" class="btn-check" name="jkel" id="editJkW" value="wanita"><label
                                        class="btn btn-outline-primary" for="editJkW">Wanita</label>
                                </div>
                            </div>
                        </div>
                        <div class="row g-3 mt-1">
                            <div class="col-md-6"><label class="form-label">NIM</label><input type="text" name="nim"
                                    id="editNim" class="form-control"></div>
                            <div class="col-md-6"><label class="form-label">No HP</label><input type="text" name="no_hp"
                                    id="editNoHp" class="form-control"></div>
                        </div>
                        <div class="mt-3"><label class="form-label">Alamat</label><textarea name="alamat"
                                id="editAlamat" class="form-control" rows="2"></textarea></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary-custom">Simpan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Detail User Modal -->
    <div class="modal fade" id="detailUserModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered ios-modal">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="ios-handle"></div>
                    <h5 class="modal-title"><i class="bi bi-person-vcard me-2"
                            style="color:var(--primary-color)"></i>Detail Pengguna</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="data-card">
                        <div class="d-flex align-items-center mb-3">
                            <div class="member-avatar" id="detailAvatar">U</div>
                            <div>
                                <div style="font-weight:600; color:#1e293b" id="detailNama">-</div>
                                <div class="text-muted" id="detailUsername">@username</div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6"><label class="text-muted">Role</label>
                                <div><strong id="detailRole">-</strong></div>
                            </div>
                            <div class="col-md-6"><label class="text-muted">Status</label>
                                <div>
                                    <span id="detailStatusBadge" class="badge bg-secondary me-2">-</span>
                                    <span id="detailStatus">-</span>
                                </div>
                            </div>
                            <div class="col-md-6"><label class="text-muted">Tanggal Daftar</label>
                                <div><strong id="detailTanggal">-</strong></div>
                            </div>
                            <div class="col-md-6"><label class="text-muted">NIM</label>
                                <div><strong id="detailNim">-</strong></div>
                            </div>
                            <div class="col-md-6"><label class="text-muted">Jenis Kelamin</label>
                                <div><strong id="detailJkel">-</strong></div>
                            </div>
                            <div class="col-md-6"><label class="text-muted">No HP</label>
                                <div><strong id="detailNoHp">-</strong></div>
                            </div>
                            <div class="col-12"><label class="text-muted">Alamat</label>
                                <div><strong id="detailAlamat">-</strong></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                </div>
            </div>
        </div>
    </div>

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
            if (link.getAttribute('href') === currentPage || (currentPage === 'anggota.php' && link.textContent
                    .trim() === 'Anggota')) {
                link.classList.add('active');
            }
        });

        const editUserModal = document.getElementById('editUserModal');
        editUserModal.addEventListener('show.bs.modal', event => {
            const button = event.relatedTarget;
            document.getElementById('editId').value = button.getAttribute('data-id');
            document.getElementById('editUsername').value = button.getAttribute('data-username');
            document.getElementById('editNama').value = button.getAttribute('data-nama');
            document.getElementById('editStatus').value = button.getAttribute('data-status');
            const jkel = button.getAttribute('data-jkel');
            document.getElementById('editJkP').checked = (jkel === 'pria');
            document.getElementById('editJkW').checked = (jkel === 'wanita');
            document.getElementById('editNim').value = button.getAttribute('data-nim') || '';
            document.getElementById('editNoHp').value = button.getAttribute('data-nohp') || '';
            document.getElementById('editAlamat').value = button.getAttribute('data-alamat') || '';
        });

        const detailUserModal = document.getElementById('detailUserModal');
        detailUserModal.addEventListener('show.bs.modal', event => {
            const button = event.relatedTarget;
            const username = button.getAttribute('data-username') || '-';
            const nama = button.getAttribute('data-nama') || '-';
            const role = button.getAttribute('data-role') || '-';
            const status = button.getAttribute('data-status') || '-';
            const tanggal = button.getAttribute('data-tanggal') || '-';
            const nim = button.getAttribute('data-nim') || '-';
            const jkel = button.getAttribute('data-jkel') || '-';
            const nohp = button.getAttribute('data-nohp') || '-';
            const alamat = button.getAttribute('data-alamat') || '-';

            document.getElementById('detailNama').textContent = nama;
            document.getElementById('detailUsername').textContent = '@' + username;
            document.getElementById('detailRole').textContent = role;
            document.getElementById('detailStatus').textContent = status;
            const badge = document.getElementById('detailStatusBadge');
            badge.classList.remove('bg-secondary', 'bg-success');
            badge.classList.add(status === 'aktif' ? 'bg-success' : 'bg-secondary');
            document.getElementById('detailTanggal').textContent = tanggal ? new Date(tanggal).toLocaleDateString(
                'id-ID') : '-';
            document.getElementById('detailNim').textContent = nim || '-';
            document.getElementById('detailJkel').textContent = jkel || '-';
            document.getElementById('detailNoHp').textContent = nohp || '-';
            document.getElementById('detailAlamat').textContent = alamat || '-';
            document.getElementById('detailAvatar').textContent = (nama || username || 'U').charAt(0).toUpperCase();
        });
    </script>
</body>

</html>