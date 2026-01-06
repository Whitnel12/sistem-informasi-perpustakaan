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
    header('Location: pengembalian_new.php?error=' . urlencode('ID peminjaman tidak valid'));
    exit;
}

// Helper functions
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
$hasUsername = table_has_column($mysqli, 'users', 'username');

$selNama = $hasNamaLengkap ? 'u.nama_lengkap' : 'u.username';
$selNim = $hasNim ? 'u.nim' : "''";

// Fetch peminjaman data
try {
    $stmt = $mysqli->prepare("SELECT 
        p.*,
        $selNama AS anggota_nama,
        $selNim AS anggota_nim
    FROM peminjaman p
    LEFT JOIN users u ON p.id_anggota = u.id_user
    WHERE p.id = ?");
    $stmt->bind_param('i', $id_peminjaman);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        header('Location: pengembalian_new.php?error=' . urlencode('Data peminjaman tidak ditemukan'));
        exit;
    }

    $peminjaman = $result->fetch_assoc();

    // Calculate days late and denda
    $tanggal_kembali = $peminjaman['tanggal_kembali'];
    $today = date('Y-m-d');

    $date1 = new DateTime($tanggal_kembali);
    $date2 = new DateTime($today);
    $interval = $date1->diff($date2);
    $hari_terlambat = max(0, $interval->days);

    $denda_per_hari = 5000; // Rp 5.000 per hari
    $total_denda = $hari_terlambat * $denda_per_hari;

    // Fetch detail buku
    $stmt2 = $mysqli->prepare("SELECT 
        d.*,
        b.judul
    FROM detail_peminjaman d
    LEFT JOIN buku b ON d.id_buku = b.$pkBuku
    WHERE d.id_peminjaman = ?");
    $stmt2->bind_param('i', $id_peminjaman);
    $stmt2->execute();
    $detail_buku = $stmt2->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    header('Location: pengembalian_new.php?error=' . urlencode('Gagal memuat data: ' . $e->getMessage()));
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bayar Denda - Perpustakaan</title>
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
            background: #f8fafc;
            min-height: 100vh;
        }

        /* Sidebar - Same as other pages */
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

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            padding: 2rem;
            min-height: 100vh;
        }

        .content-wrapper {
            max-width: 900px;
            margin: 0 auto;
        }

        .page-title {
            font-size: 2rem;
            font-weight: 700;
            color: #1e293b;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            background: white;
            padding: 1.5rem 2rem;
            border-radius: 16px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
        }

        .data-card {
            background: white;
            border-radius: 16px;
            padding: 2.5rem;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            margin-bottom: 1.5rem;
            border: 1px solid #e2e8f0;
        }

        .section-card {
            background: #fafbfc;
            border-radius: 12px;
            padding: 1.5rem;
            margin-bottom: 1.5rem;
            border: 1px solid #e2e8f0;
            transition: all 0.3s ease;
        }

        .section-card:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.05);
            transform: translateY(-2px);
        }

        .section-header {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-bottom: 1rem;
            padding-bottom: 0.75rem;
            border-bottom: 2px solid #e2e8f0;
        }

        .section-header h3 {
            font-size: 1.125rem;
            font-weight: 600;
            color: #1e293b;
            margin: 0;
        }

        .section-header i {
            font-size: 1.5rem;
            color: var(--primary-color);
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
        }

        .info-item {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
        }

        .info-label {
            font-size: 0.75rem;
            font-weight: 600;
            color: #64748b;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
        }

        .info-value {
            font-size: 1rem;
            font-weight: 600;
            color: #1e293b;
        }

        .detail-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .detail-item {
            background: white;
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 0.75rem;
            border: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .detail-item-content {
            flex: 1;
        }

        .detail-item-title {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.25rem;
        }

        .qty-badge {
            background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
            color: white;
            padding: 0.35rem 0.75rem;
            border-radius: 20px;
            font-size: 0.875rem;
            font-weight: 600;
        }

        .denda-box {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);
            border: 2px solid #fca5a5;
            border-radius: 16px;
            padding: 2rem;
            margin: 2rem 0;
            box-shadow: 0 8px 24px rgba(239, 68, 68, 0.15);
            position: relative;
            overflow: hidden;
        }

        .denda-box::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: linear-gradient(90deg, #ef4444 0%, #dc2626 100%);
        }

        .denda-title {
            font-size: 0.875rem;
            font-weight: 600;
            color: #991b1b;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .denda-amount {
            font-size: 2rem;
            font-weight: 700;
            color: #dc2626;
        }

        .denda-info {
            font-size: 0.875rem;
            color: #991b1b;
            margin-top: 0.5rem;
        }

        .form-group {
            margin-bottom: 1.5rem;
        }

        .form-label {
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.5rem;
            display: block;
        }

        .form-control {
            width: 100%;
            padding: 0.75rem;
            border: 2px solid #e2e8f0;
            border-radius: 8px;
            font-size: 0.875rem;
            transition: all 0.3s ease;
        }

        .form-control:focus {
            outline: none;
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
            text-decoration: none;
            display: inline-block;
            cursor: pointer;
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
            cursor: pointer;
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

        .alert {
            padding: 1rem;
            border-radius: 8px;
            margin-bottom: 1.5rem;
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
        }
    </style>
</head>

<body>
    <!-- Sidebar -->
    <div class="sidebar" id="sidebar">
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
                <a href="peminjaman_new.php" class="nav-link">
                    <i class="bi bi-arrow-up-circle"></i>
                    <span>Peminjaman</span>
                </a>
                <a href="pengembalian_new.php" class="nav-link active">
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
                <i class="bi bi-cash-coin" style="color: #dc2626;"></i>
                Pembayaran Denda
            </h1>

            <?php if (!empty($error)): ?>
                <div class="alert alert-danger">
                    <i class="bi bi-exclamation-triangle-fill me-2"></i><?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <div class="data-card">
                <!-- Informasi Peminjam -->
                <div class="section-card">
                    <div class="section-header">
                        <i class="bi bi-person-circle"></i>
                        <h3>Informasi Peminjam</h3>
                    </div>
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-person-fill me-1"></i>Nama</div>
                            <div class="info-value"><?php echo htmlspecialchars($peminjaman['anggota_nama']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-card-heading me-1"></i>NIM</div>
                            <div class="info-value"><?php echo htmlspecialchars($peminjaman['anggota_nim'] ?: '-'); ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Informasi Peminjaman -->
                <div class="section-card">
                    <div class="section-header">
                        <i class="bi bi-calendar-check"></i>
                        <h3>Informasi Peminjaman</h3>
                    </div>
                    <div class="info-grid">
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-hash me-1"></i>No. Peminjaman</div>
                            <div class="info-value"><?php echo htmlspecialchars($peminjaman['no_peminjaman']); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-calendar-event me-1"></i>Tanggal Pinjam</div>
                            <div class="info-value">
                                <?php echo date('d/m/Y', strtotime($peminjaman['tanggal_pinjam'])); ?></div>
                        </div>
                        <div class="info-item">
                            <div class="info-label"><i class="bi bi-calendar-x me-1"></i>Batas Kembali</div>
                            <div class="info-value">
                                <?php echo date('d/m/Y', strtotime($peminjaman['tanggal_kembali'])); ?></div>
                        </div>
                    </div>
                </div>

                <!-- Daftar Buku -->
                <div class="section-card">
                    <div class="section-header">
                        <i class="bi bi-books"></i>
                        <h3>Daftar Buku Dipinjam</h3>
                    </div>
                    <ul class="detail-list">
                        <?php if (!empty($detail_buku)): ?>
                            <?php foreach ($detail_buku as $idx => $buku): ?>
                                <li class="detail-item">
                                    <div class="detail-item-content">
                                        <div class="detail-item-title">
                                            <?php echo ($idx + 1) . '. ' . htmlspecialchars($buku['judul'] ?? 'N/A'); ?>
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

                <!-- Informasi Denda -->
                <div class="denda-box">
                    <div class="denda-title">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        Total Denda
                    </div>
                    <div class="denda-amount">Rp <?php echo number_format($total_denda, 0, ',', '.'); ?></div>
                    <div class="denda-info">
                        <i class="bi bi-info-circle me-1"></i>
                        Keterlambatan: <?php echo $hari_terlambat; ?> hari × Rp
                        <?php echo number_format($denda_per_hari, 0, ',', '.'); ?> = Rp
                        <?php echo number_format($total_denda, 0, ',', '.'); ?>
                    </div>
                </div>

                <!-- Form Pembayaran -->
                <form method="POST" action="peminjaman_action_new.php"
                    onsubmit="return confirm('Konfirmasi pembayaran denda sebesar Rp <?php echo number_format($total_denda, 0, ',', '.'); ?>?');">
                    <input type="hidden" name="action" value="finish">
                    <input type="hidden" name="id" value="<?php echo (int)$id_peminjaman; ?>">
                    <input type="hidden" name="jumlah_denda" value="<?php echo $total_denda; ?>">
                    <input type="hidden" name="hari_terlambat" value="<?php echo $hari_terlambat; ?>">

                    <div class="form-group">
                        <label class="form-label" for="metode_pembayaran">
                            <i class="bi bi-credit-card me-1"></i>Metode Pembayaran
                        </label>
                        <select class="form-control" id="metode_pembayaran" name="metode_pembayaran" required>
                            <option value="">Pilih metode pembayaran</option>
                            <option value="tunai">Tunai</option>
                            <option value="transfer">Transfer Bank</option>
                            <option value="e-wallet">E-Wallet</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="keterangan">
                            <i class="bi bi-chat-text me-1"></i>Keterangan (Opsional)
                        </label>
                        <textarea class="form-control" id="keterangan" name="keterangan" rows="3"
                            placeholder="Tambahkan catatan jika diperlukan"></textarea>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <a href="pengembalian_new.php?id=<?php echo $id_peminjaman; ?>" class="btn-outline-custom">
                            <i class="bi bi-arrow-left"></i> Kembali
                        </a>
                        <button type="submit" class="btn-danger-custom">
                            <i class="bi bi-cash-coin"></i> Konfirmasi Pembayaran
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>