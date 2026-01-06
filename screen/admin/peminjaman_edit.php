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

$error = $_GET['error'] ?? '';
$id_peminjaman = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id_peminjaman <= 0) {
    header('Location: peminjaman_new.php?error=' . urlencode('ID peminjaman tidak valid'));
    exit;
}

// Helper functions
function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

$pkBuku = buku_pk_col($mysqli);

// Fetch peminjaman data
try {
    $stmt = $mysqli->prepare("SELECT p.*, u.nama_lengkap, u.username 
        FROM peminjaman p
        LEFT JOIN users u ON p.id_anggota = u.id_user
        WHERE p.id = ?");
    $stmt->bind_param('i', $id_peminjaman);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        header('Location: peminjaman_new.php?error=' . urlencode('Data peminjaman tidak ditemukan'));
        exit;
    }

    $peminjaman = $result->fetch_assoc();

    // Fetch detail buku
    $stmt2 = $mysqli->prepare("SELECT d.*, b.judul, b.jumlah as stok_tersedia
        FROM detail_peminjaman d
        LEFT JOIN buku b ON d.id_buku = b.$pkBuku
        WHERE d.id_peminjaman = ?");
    $stmt2->bind_param('i', $id_peminjaman);
    $stmt2->execute();
    $detail_buku = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);

    // Fetch all anggota for dropdown
    $anggota_query = "SELECT id_user, nama_lengkap, username, nim FROM users WHERE role = 'user' ORDER BY nama_lengkap";
    $anggota_result = $mysqli->query($anggota_query);
    $anggota_list = $anggota_result->fetch_all(MYSQLI_ASSOC);

    // Fetch all buku for dropdown
    $buku_query = "SELECT $pkBuku as id_buku, judul, jumlah FROM buku WHERE jumlah > 0 ORDER BY judul";
    $buku_result = $mysqli->query($buku_query);
    $buku_list = $buku_result->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    header('Location: peminjaman_new.php?error=' . urlencode('Gagal memuat data: ' . $e->getMessage()));
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Peminjaman - Perpustakaan</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --sidebar-width: 260px;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
        }

        /* Copy sidebar styles from peminjaman_new.php */
        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            height: 100vh;
            width: var(--sidebar-width);
            background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%);
            padding: 1.5rem 0;
            box-shadow: 4px 0 10px rgba(0, 0, 0, 0.1);
            overflow-y: auto;
            z-index: 1000;
            transition: transform 0.3s ease;
        }

        .sidebar-header {
            padding: 0 1.5rem 1.5rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 1.5rem;
        }

        .sidebar-brand {
            font-size: 1.25rem;
            font-weight: 700;
            color: white;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .sidebar-brand i {
            font-size: 1.75rem;
            color: var(--primary-color);
        }

        .nav-section {
            padding: 0 1rem;
            margin-bottom: 1.5rem;
        }

        .nav-section-title {
            font-size: 0.75rem;
            font-weight: 600;
            color: #94a3b8;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 0 0.5rem;
            margin-bottom: 0.5rem;
        }

        .nav-link {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            padding: 0.75rem 1rem;
            color: #cbd5e1;
            text-decoration: none;
            border-radius: 8px;
            margin-bottom: 0.25rem;
            transition: all 0.3s ease;
            font-size: 0.875rem;
        }

        .nav-link:hover {
            background: rgba(99, 102, 241, 0.1);
            color: white;
            transform: translateX(4px);
        }

        .nav-link.active {
            background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%);
            color: white;
            font-weight: 600;
        }

        .nav-link i {
            font-size: 1.25rem;
            width: 24px;
            text-align: center;
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 2rem;
            min-height: 100vh;
        }

        .content-wrapper {
            max-width: 1200px;
            margin: 0 auto;
        }

        .page-title {
            font-size: 2rem;
            font-weight: 700;
            color: white;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .data-card {
            background: white;
            border-radius: 16px;
            padding: 2rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.15);
            margin-bottom: 1.5rem;
        }

        .form-label {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.5rem;
        }

        .form-control {
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.625rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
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
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(99, 102, 241, 0.35);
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
        }

        .btn-outline-custom:hover {
            background: var(--primary-color);
            color: white;
        }

        .buku-item {
            background: #f8fafc;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
        }

        .btn-remove {
            background: #fee2e2;
            color: #dc2626;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.875rem;
            cursor: pointer;
        }

        .btn-remove:hover {
            background: #dc2626;
            color: white;
        }

        .btn-add-buku {
            background: #e0e7ff;
            color: var(--primary-color);
            border: 2px dashed var(--primary-color);
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-add-buku:hover {
            background: var(--primary-color);
            color: white;
        }
    </style>
</head>

<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <a href="dashboard.php" class="sidebar-brand">
                <i class="bi bi-book-fill"></i>
                <span>Perpustakaan</span>
            </a>
        </div>

        <nav>
            <div class="nav-section">
                <div class="nav-section-title">Menu Utama</div>
                <a href="dashboard.php" class="nav-link">
                    <i class="bi bi-speedometer2"></i>
                    <span>Dashboard</span>
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">Transaksi</div>
                <a href="peminjaman_new.php" class="nav-link active">
                    <i class="bi bi-arrow-up-circle"></i>
                    <span>Peminjaman</span>
                </a>
                <a href="pengembalian_new.php" class="nav-link">
                    <i class="bi bi-arrow-down-circle"></i>
                    <span>Pengembalian</span>
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">Master Data</div>
                <a href="buku.php" class="nav-link">
                    <i class="bi bi-book"></i>
                    <span>Buku</span>
                </a>
                <a href="anggota.php" class="nav-link">
                    <i class="bi bi-people"></i>
                    <span>Anggota</span>
                </a>
                <a href="kategori.php" class="nav-link">
                    <i class="bi bi-tags"></i>
                    <span>Kategori</span>
                </a>
                <a href="penerbit.php" class="nav-link">
                    <i class="bi bi-building"></i>
                    <span>Penerbit</span>
                </a>
            </div>

            <div class="nav-section">
                <div class="nav-section-title">Akun</div>
                <a href="../../auth/logout.php" class="nav-link">
                    <i class="bi bi-box-arrow-right"></i>
                    <span>Logout</span>
                </a>
            </div>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="content-wrapper">
            <h1 class="page-title">
                <i class="bi bi-pencil-square"></i>
                Edit Peminjaman
            </h1>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <div class="data-card">
                <form method="POST" action="peminjaman_action_update.php">
                    <input type="hidden" name="id_peminjaman" value="<?php echo $id_peminjaman; ?>">

                    <div class="row mb-4">
                        <div class="col-md-4">
                            <label class="form-label">
                                <i class="bi bi-person-fill me-1"></i>Anggota
                            </label>
                            <select class="form-control" name="id_anggota" required>
                                <option value="">Pilih Anggota</option>
                                <?php foreach ($anggota_list as $anggota): ?>
                                    <option value="<?php echo $anggota['id_user']; ?>"
                                        <?php echo ($anggota['id_user'] == $peminjaman['id_anggota']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($anggota['nama_lengkap'] ?? $anggota['username']); ?>
                                        <?php if (!empty($anggota['nim'])): ?>
                                            (<?php echo htmlspecialchars($anggota['nim']); ?>)
                                        <?php endif; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">
                                <i class="bi bi-calendar-event me-1"></i>Tanggal Pinjam
                            </label>
                            <input type="date" class="form-control" name="tanggal_pinjam"
                                value="<?php echo htmlspecialchars($peminjaman['tanggal_pinjam']); ?>" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">
                                <i class="bi bi-calendar-x me-1"></i>Tanggal Kembali
                            </label>
                            <input type="date" class="form-control" name="tanggal_kembali"
                                value="<?php echo htmlspecialchars($peminjaman['tanggal_kembali']); ?>" required>
                        </div>
                    </div>

                    <hr class="my-4">

                    <h5 class="mb-3">
                        <i class="bi bi-books me-2"></i>Daftar Buku
                    </h5>

                    <div id="bukuContainer">
                        <?php foreach ($detail_buku as $idx => $detail): ?>
                            <div class="buku-item">
                                <div class="row align-items-end">
                                    <div class="col-md-6">
                                        <label class="form-label">Buku</label>
                                        <select class="form-control" name="buku[<?php echo $idx; ?>][id_buku]" required>
                                            <option value="">Pilih Buku</option>
                                            <?php foreach ($buku_list as $buku): ?>
                                                <option value="<?php echo $buku['id_buku']; ?>"
                                                    <?php echo ($buku['id_buku'] == $detail['id_buku']) ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($buku['judul']); ?> (Stok: <?php echo $buku['jumlah']; ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <input type="hidden" name="buku[<?php echo $idx; ?>][id_detail]" value="<?php echo $detail['id_detail']; ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Jumlah</label>
                                        <input type="number" class="form-control" name="buku[<?php echo $idx; ?>][jumlah]"
                                            value="<?php echo $detail['jumlah']; ?>" min="1" required>
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Keterangan</label>
                                        <input type="text" class="form-control" name="buku[<?php echo $idx; ?>][keterangan]"
                                            value="<?php echo htmlspecialchars($detail['keterangan'] ?? ''); ?>" placeholder="Opsional">
                                    </div>
                                    <div class="col-md-1">
                                        <button type="button" class="btn-remove" onclick="removeBukuItem(this)">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button type="button" class="btn-add-buku w-100 mb-4" onclick="addBukuItem()">
                        <i class="bi bi-plus-circle me-2"></i>Tambah Buku
                    </button>

                    <div class="d-flex justify-content-between">
                        <a href="peminjaman_new.php" class="btn-outline-custom">
                            <i class="bi bi-arrow-left me-2"></i>Kembali
                        </a>
                        <button type="submit" class="btn-primary-custom">
                            <i class="bi bi-check-circle me-2"></i>Simpan Perubahan
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let bukuIndex = <?php echo count($detail_buku); ?>;

        function addBukuItem() {
            const container = document.getElementById('bukuContainer');
            const newItem = document.createElement('div');
            newItem.className = 'buku-item';
            newItem.innerHTML = `
                <div class="row align-items-end">
                    <div class="col-md-6">
                        <label class="form-label">Buku</label>
                        <select class="form-control" name="buku[${bukuIndex}][id_buku]" required>
                            <option value="">Pilih Buku</option>
                            <?php foreach ($buku_list as $buku): ?>
                                <option value="<?php echo $buku['id_buku']; ?>">
                                    <?php echo htmlspecialchars($buku['judul']); ?> (Stok: <?php echo $buku['jumlah']; ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Jumlah</label>
                        <input type="number" class="form-control" name="buku[${bukuIndex}][jumlah]" min="1" value="1" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Keterangan</label>
                        <input type="text" class="form-control" name="buku[${bukuIndex}][keterangan]" placeholder="Opsional">
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn-remove" onclick="removeBukuItem(this)">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            `;
            container.appendChild(newItem);
            bukuIndex++;
        }

        function removeBukuItem(button) {
            const bukuItem = button.closest('.buku-item');
            if (document.querySelectorAll('.buku-item').length > 1) {
                bukuItem.remove();
            } else {
                alert('Minimal harus ada 1 buku');
            }
        }
    </script>
</body>

</html>