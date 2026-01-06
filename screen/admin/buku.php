<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: ../../auth/login.php');
    exit();
}

// Alerts
$success = $_GET['success'] ?? '';
$error = $_GET['error'] ?? '';

// Ensure buku table and required columns exist (non-destructive)
$mysqli->query("CREATE TABLE IF NOT EXISTS buku (
    id INT AUTO_INCREMENT PRIMARY KEY,
    judul VARCHAR(255) NOT NULL,
    isbn VARCHAR(50),
    halaman INT DEFAULT 0,
    jumlah INT DEFAULT 0,
    tahun_terbit INT,
    sinopsis TEXT,
    penulis VARCHAR(255),
    id_kategori INT,
    id_penerbit INT,
    gambar VARCHAR(255),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB");

// Add missing columns if table pre-existed with older schema
function ensureColumn($mysqli, $table, $columnDef)
{
    [$name] = explode(' ', $columnDef, 2);
    $name = trim($name);
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $nameEsc = $mysqli->real_escape_string($name);
    $checkSql = "SHOW COLUMNS FROM $tableEsc LIKE '$nameEsc'";
    $checkRes = $mysqli->query($checkSql);
    if ($checkRes && $checkRes->num_rows === 0) {
        $mysqli->query("ALTER TABLE $tableEsc ADD $columnDef");
    }
}
ensureColumn($mysqli, 'buku', 'isbn VARCHAR(50)');
ensureColumn($mysqli, 'buku', 'halaman INT DEFAULT 0');
ensureColumn($mysqli, 'buku', 'jumlah INT DEFAULT 0');
ensureColumn($mysqli, 'buku', 'tahun_terbit INT');
ensureColumn($mysqli, 'buku', 'sinopsis TEXT');
ensureColumn($mysqli, 'buku', 'penulis VARCHAR(255)');
ensureColumn($mysqli, 'buku', 'id_kategori INT');
ensureColumn($mysqli, 'buku', 'id_penerbit INT');
ensureColumn($mysqli, 'buku', 'gambar VARCHAR(255)');
ensureColumn($mysqli, 'buku', 'created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP');
ensureColumn($mysqli, 'buku', 'updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');

// Ensure foreign key constraint from buku.id_penerbit -> penerbit.id_penerbit
// Adds index if missing and then adds a FK with safe ON DELETE behavior.
$fkCheckSql = "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE "
    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'buku' "
    . "AND COLUMN_NAME = 'id_penerbit' AND REFERENCED_TABLE_NAME = 'penerbit'";
$fkRes = $mysqli->query($fkCheckSql);
$existingFk = null;
if ($fkRes && $fkRes->num_rows > 0) {
    $row = $fkRes->fetch_assoc();
    $existingFk = $row['CONSTRAINT_NAME'] ?? null;
}

// Clean up any existing buku.id_penerbit values that don't reference penerbit
// (prevent FK creation from failing due to orphaned values)
$mysqli->query("UPDATE buku b LEFT JOIN penerbit p ON b.id_penerbit = p.id_penerbit SET b.id_penerbit = NULL WHERE b.id_penerbit IS NOT NULL AND p.id_penerbit IS NULL");

// Ensure index exists
$idxRes = $mysqli->query("SHOW INDEX FROM `buku` WHERE Column_name = 'id_penerbit'");
if (!($idxRes && $idxRes->num_rows > 0)) {
    try {
        $mysqli->query("ALTER TABLE `buku` ADD INDEX (`id_penerbit`)");
    } catch (mysqli_sql_exception $e) {
        // ignore index creation errors
    }
}

// If an existing FK exists, drop it (we'll recreate with ON DELETE RESTRICT)
if ($existingFk) {
    try {
        $safeName = $mysqli->real_escape_string($existingFk);
        $mysqli->query("ALTER TABLE `buku` DROP FOREIGN KEY `" . $safeName . "`");
    } catch (mysqli_sql_exception $e) {
        // ignore drop errors
    }
}

// Add FK with ON DELETE RESTRICT to prevent removing penerbit while referenced
try {
    $mysqli->query("ALTER TABLE `buku` ADD CONSTRAINT `fk_buku_penerbit` FOREIGN KEY (`id_penerbit`) REFERENCES `penerbit`(`id_penerbit`) ON DELETE RESTRICT ON UPDATE CASCADE");
} catch (mysqli_sql_exception $e) {
    // If FK addition fails, don't throw fatal — leave schema as-is.
}

// --- Ensure foreign key constraint from buku.id_kategori -> kategori.id_kategori
$fkCheckSql2 = "SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE "
    . "WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'buku' "
    . "AND COLUMN_NAME = 'id_kategori' AND REFERENCED_TABLE_NAME = 'kategori'";
$fkRes2 = $mysqli->query($fkCheckSql2);
$existingFk2 = null;
if ($fkRes2 && $fkRes2->num_rows > 0) {
    $row2 = $fkRes2->fetch_assoc();
    $existingFk2 = $row2['CONSTRAINT_NAME'] ?? null;
}

// Clean up orphaned kategori references
$mysqli->query("UPDATE buku b LEFT JOIN kategori k ON b.id_kategori = k.id_kategori SET b.id_kategori = NULL WHERE b.id_kategori IS NOT NULL AND k.id_kategori IS NULL");

// Ensure index exists for id_kategori
$idxRes2 = $mysqli->query("SHOW INDEX FROM `buku` WHERE Column_name = 'id_kategori'");
if (!($idxRes2 && $idxRes2->num_rows > 0)) {
    try {
        $mysqli->query("ALTER TABLE `buku` ADD INDEX (`id_kategori`)");
    } catch (mysqli_sql_exception $e) {
        // ignore
    }
}

// Drop existing FK if present then recreate with RESTRICT
if ($existingFk2) {
    try {
        $safeName2 = $mysqli->real_escape_string($existingFk2);
        $mysqli->query("ALTER TABLE `buku` DROP FOREIGN KEY `" . $safeName2 . "`");
    } catch (mysqli_sql_exception $e) {
        // ignore
    }
}
try {
    $mysqli->query("ALTER TABLE `buku` ADD CONSTRAINT `fk_buku_kategori` FOREIGN KEY (`id_kategori`) REFERENCES `kategori`(`id_kategori`) ON DELETE RESTRICT ON UPDATE CASCADE");
} catch (mysqli_sql_exception $e) {
    // ignore
}

// Helper: detect PK column name (id or id_buku)
function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM `buku` LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM `buku` LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

// Fetch kategori & penerbit for selects
$kategori = [];
if ($kr = $mysqli->query("SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC")) {
    $kategori = $kr->fetch_all(MYSQLI_ASSOC);
}
$penerbit = [];
if ($pr = $mysqli->query("SELECT id_penerbit, penerbit FROM penerbit ORDER BY penerbit ASC")) {
    $penerbit = $pr->fetch_all(MYSQLI_ASSOC);
}

// Fetch books with joins
$books = [];
$pk = buku_pk_col($mysqli);
$query = "SELECT b.*, k.nama_kategori, p.penerbit AS nama_penerbit, b." . $pk . " AS book_id
          FROM buku b
          LEFT JOIN kategori k ON b.id_kategori = k.id_kategori
          LEFT JOIN penerbit p ON b.id_penerbit = p.id_penerbit
          ORDER BY book_id DESC, b.judul ASC";
$result = $mysqli->query($query);
if ($result) {
    $books = $result->fetch_all(MYSQLI_ASSOC);
}

?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Buku - Sistem Informasi Perpustakaan</title>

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

        .alert {
            border-radius: 12px;
            border: none;
            margin-bottom: 20px;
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
                    <a href="anggota.php" class="menu-link">
                        <i class="bi bi-people"></i>
                        <span>Anggota</span>
                    </a>
                </div>
                <div class="menu-item">
                    <a href="buku.php" class="menu-link active">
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
                <h1 class="page-title">
                    <i class="bi bi-book me-2" style="color: var(--primary-color);"></i>
                    Data Buku
                </h1>
                <button class="btn btn-primary-custom" data-bs-toggle="modal" data-bs-target="#addBookModal">
                    <i class="bi bi-plus-circle me-2"></i>
                    Tambah Buku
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
                                <th>Sampul</th>
                                <th>Judul</th>
                                <th>Penulis</th>
                                <th>Kategori</th>
                                <th>Penerbit</th>
                                <th>Tahun</th>
                                <th>ISBN</th>
                                <th>Halaman</th>
                                <th>Jumlah</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($books)): ?>
                                <tr>
                                    <td colspan="11" class="text-center text-muted py-4">
                                        <i class="bi bi-inbox me-2"></i>
                                        Belum ada data buku
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($books as $index => $book): ?>
                                    <tr>
                                        <td><?php echo $index + 1; ?></td>
                                        <td>
                                            <?php if (!empty($book['gambar'])): ?>
                                                <img src="../../<?php echo htmlspecialchars($book['gambar']); ?>" alt="Cover"
                                                    style="width:45px;height:65px;object-fit:cover;border-radius:6px;border:1px solid #e5e7eb;">
                                            <?php else: ?>
                                                <span class="badge bg-light text-dark">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo htmlspecialchars($book['judul'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($book['penulis'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($book['nama_kategori'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($book['nama_penerbit'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($book['tahun_terbit'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($book['isbn'] ?? '-'); ?></td>
                                        <td><?php echo htmlspecialchars($book['halaman'] ?? '-'); ?></td>
                                        <td><span
                                                class="badge bg-primary"><?php echo htmlspecialchars($book['jumlah'] ?? 0); ?></span>
                                        </td>
                                        <td>
                                            <button class="btn btn-action btn-edit" data-bs-toggle="modal"
                                                data-bs-target="#editBookModal"
                                                data-id="<?php echo (int)($book['book_id'] ?? 0); ?>"
                                                data-judul="<?php echo htmlspecialchars($book['judul']); ?>"
                                                data-isbn="<?php echo htmlspecialchars($book['isbn']); ?>"
                                                data-halaman="<?php echo (int)($book['halaman'] ?? 0); ?>"
                                                data-jumlah="<?php echo (int)($book['jumlah'] ?? 0); ?>"
                                                data-tahun="<?php echo (int)($book['tahun_terbit'] ?? 0); ?>"
                                                data-sinopsis="<?php echo htmlspecialchars($book['sinopsis'] ?? ''); ?>"
                                                data-penulis="<?php echo htmlspecialchars($book['penulis'] ?? ''); ?>"
                                                data-kategori="<?php echo (int)($book['id_kategori'] ?? 0); ?>"
                                                data-penerbit="<?php echo (int)($book['id_penerbit'] ?? 0); ?>">
                                                <i class="bi bi-pencil"></i> Edit
                                            </button>
                                            <form action="buku_action.php" method="post" style="display:inline"
                                                onsubmit="return confirm('Yakin ingin menghapus buku ini?')">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id"
                                                    value="<?php echo (int)($book['book_id'] ?? 0); ?>">
                                                <button class="btn btn-action btn-delete" type="submit">
                                                    <i class="bi bi-trash"></i> Hapus
                                                </button>
                                            </form>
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

    <!-- Add Book Modal -->
    <div class="modal fade" id="addBookModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-plus-circle me-2" style="color: var(--primary-color);"></i>
                        Tambah Buku Baru
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="buku_action.php" enctype="multipart/form-data">
                    <div class="modal-body">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="card h-100"
                                    style="border-radius:12px;border:1px dashed #c7c9d1;background:#fafafe">
                                    <div
                                        class="card-body d-flex flex-column align-items-center justify-content-center text-center">
                                        <img id="previewAdd" src="" alt="Preview"
                                            style="width:140px;height:200px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;display:none;" />
                                        <div id="placeholderAdd" style="color:#64748b">
                                            <i class="bi bi-image" style="font-size:2rem;color:#6366f1"></i>
                                            <div class="mt-2">Sampul Buku</div>
                                            <small class="text-muted">PNG/JPG/WebP, max 2MB</small>
                                        </div>
                                        <input type="file" class="form-control mt-3" name="gambar"
                                            accept="image/png,image/jpeg,image/webp"
                                            onchange="previewImage(this, 'previewAdd', 'placeholderAdd')">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Judul Buku <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="judul" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Penulis <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="penulis" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">ISBN</label>
                                        <input type="text" class="form-control" name="isbn">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Tahun Terbit</label>
                                        <input type="number" class="form-control" name="tahun_terbit" min="1900"
                                            max="2099">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Halaman</label>
                                        <input type="number" class="form-control" name="halaman" min="0" max="10000">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Jumlah <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" name="jumlah" min="0" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Kategori <span class="text-danger">*</span></label>
                                        <select name="id_kategori" class="form-select" required>
                                            <option value="">-- Pilih Kategori --</option>
                                            <?php foreach ($kategori as $k): ?>
                                                <option value="<?php echo (int)$k['id_kategori']; ?>">
                                                    <?php echo htmlspecialchars($k['nama_kategori']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Penerbit <span class="text-danger">*</span></label>
                                        <select name="id_penerbit" class="form-select" required>
                                            <option value="">-- Pilih Penerbit --</option>
                                            <?php foreach ($penerbit as $p): ?>
                                                <option value="<?php echo (int)$p['id_penerbit']; ?>">
                                                    <?php echo htmlspecialchars($p['penerbit']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Sinopsis</label>
                                        <textarea class="form-control" name="sinopsis" rows="4"
                                            placeholder="Ringkasan buku"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary-custom" name="action" value="add">
                            <i class="bi bi-save me-2"></i>Simpan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Book Modal -->
    <div class="modal fade" id="editBookModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil me-2" style="color: var(--primary-color);"></i>
                        Edit Buku
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="buku_action.php" enctype="multipart/form-data">
                    <div class="modal-body">
                        <input type="hidden" name="id" id="editId">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <div class="card h-100"
                                    style="border-radius:12px;border:1px dashed #c7c9d1;background:#fafafe">
                                    <div
                                        class="card-body d-flex flex-column align-items-center justify-content-center text-center">
                                        <img id="previewEdit" src="" alt="Preview"
                                            style="width:140px;height:200px;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb;display:none;" />
                                        <div id="placeholderEdit" style="color:#64748b">
                                            <i class="bi bi-image" style="font-size:2rem;color:#6366f1"></i>
                                            <div class="mt-2">Sampul Buku</div>
                                            <small class="text-muted">PNG/JPG/WebP, max 2MB</small>
                                        </div>
                                        <input type="file" class="form-control mt-3" name="gambar"
                                            accept="image/png,image/jpeg,image/webp"
                                            onchange="previewImage(this, 'previewEdit', 'placeholderEdit')">
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-8">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Judul Buku <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="judul" id="editJudul" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Penulis <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" name="penulis" id="editPenulis"
                                            required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">ISBN</label>
                                        <input type="text" class="form-control" name="isbn" id="editIsbn">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Tahun Terbit</label>
                                        <input type="number" class="form-control" name="tahun_terbit" id="editTahun"
                                            min="1900" max="2099">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Halaman</label>
                                        <input type="number" class="form-control" name="halaman" id="editHalaman"
                                            min="0" max="10000">
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Jumlah <span class="text-danger">*</span></label>
                                        <input type="number" class="form-control" name="jumlah" id="editJumlah" min="0"
                                            required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Kategori <span class="text-danger">*</span></label>
                                        <select name="id_kategori" class="form-select" id="editKategori" required>
                                            <option value="">-- Pilih Kategori --</option>
                                            <?php foreach ($kategori as $k): ?>
                                                <option value="<?php echo (int)$k['id_kategori']; ?>">
                                                    <?php echo htmlspecialchars($k['nama_kategori']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Penerbit <span class="text-danger">*</span></label>
                                        <select name="id_penerbit" class="form-select" id="editPenerbit" required>
                                            <option value="">-- Pilih Penerbit --</option>
                                            <?php foreach ($penerbit as $p): ?>
                                                <option value="<?php echo (int)$p['id_penerbit']; ?>">
                                                    <?php echo htmlspecialchars($p['penerbit']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Sinopsis</label>
                                        <textarea class="form-control" name="sinopsis" id="editSinopsis" rows="4"
                                            placeholder="Ringkasan buku"></textarea>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary-custom" name="action" value="edit">
                            <i class="bi bi-save me-2"></i>Simpan Perubahan
                        </button>
                    </div>
                </form>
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

        function previewImage(input, previewId, placeholderId) {
            const file = input.files[0];
            const preview = document.getElementById(previewId);
            const placeholder = document.getElementById(placeholderId);
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    preview.src = e.target.result;
                    preview.style.display = 'block';
                    if (placeholder) placeholder.style.display = 'none';
                };
                reader.readAsDataURL(file);
            } else {
                preview.src = '';
                preview.style.display = 'none';
                if (placeholder) placeholder.style.display = 'block';
            }
        }

        const editModal = document.getElementById('editBookModal');
        editModal.addEventListener('show.bs.modal', event => {
            const b = event.relatedTarget;
            document.getElementById('editId').value = b.getAttribute('data-id');
            document.getElementById('editJudul').value = b.getAttribute('data-judul');
            document.getElementById('editIsbn').value = b.getAttribute('data-isbn');
            document.getElementById('editHalaman').value = b.getAttribute('data-halaman');
            document.getElementById('editJumlah').value = b.getAttribute('data-jumlah');
            document.getElementById('editTahun').value = b.getAttribute('data-tahun');
            document.getElementById('editSinopsis').value = b.getAttribute('data-sinopsis');
            document.getElementById('editPenulis').value = b.getAttribute('data-penulis');
            document.getElementById('editKategori').value = b.getAttribute('data-kategori');
            document.getElementById('editPenerbit').value = b.getAttribute('data-penerbit');
        });
    </script>
</body>

</html>