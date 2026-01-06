<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

// Admin guard
if (($_SESSION['role'] ?? '') !== 'admin') {
    http_response_code(403);
    echo '<div class="alert alert-danger">Akses ditolak</div>';
    exit;
}

$id = (int)($_GET['id'] ?? 0);

if ($id <= 0) {
    echo '<div class="alert alert-danger">ID peminjaman tidak valid</div>';
    exit;
}

function table_has_column(mysqli $mysqli, string $table, string $column): bool
{
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $colEsc = $mysqli->real_escape_string($column);
    $res = $mysqli->query("SHOW COLUMNS FROM $tableEsc LIKE '$colEsc'");
    return (bool)($res && $res->num_rows > 0);
}

$hasNim = table_has_column($mysqli, 'users', 'nim');
$hasHp = table_has_column($mysqli, 'users', 'no_hp');
$selNim = $hasNim ? 'u.nim' : "'' AS nim";
$selHp = $hasHp ? 'u.no_hp' : "'' AS no_hp";

// Fetch peminjaman detail
$stmt = $mysqli->prepare("SELECT p.*, u.nama_lengkap, $selNim, $selHp 
    FROM peminjaman p
    LEFT JOIN users u ON p.id_anggota = u.id_user
    WHERE p.id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$result = $stmt->get_result();
$peminjaman = $result->fetch_assoc();
$stmt->close();

if (!$peminjaman) {
    echo '<div class="alert alert-danger">Peminjaman tidak ditemukan</div>';
    exit;
}

// Detect PK column for buku
$pk_buku = 'id';
$res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
if ($res && $res->num_rows == 0) $pk_buku = 'id_buku';

$hasIsbn = table_has_column($mysqli, 'buku', 'isbn');
$selIsbn = $hasIsbn ? 'b.isbn' : "'' AS isbn";

// Fetch detail buku
$stmt = $mysqli->prepare("SELECT d.*, b.judul, $selIsbn 
    FROM detail_peminjaman d
    LEFT JOIN buku b ON d.id_buku = b.$pk_buku
    WHERE d.id_peminjaman = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$result = $stmt->get_result();
$details = [];
while ($row = $result->fetch_assoc()) {
    $details[] = $row;
}
$stmt->close();

// Calculate total
$total_buku = 0;
foreach ($details as $d) {
    $total_buku += (int)$d['jumlah'];
}

// Status badge
$status_class = 'badge-' . $peminjaman['status'];
$status_icon = $peminjaman['status'] === 'aktif' ? 'hourglass-split' : ($peminjaman['status'] === 'selesai' ? 'check-circle' : 'exclamation-triangle');
?>

<style>
    .info-label {
        font-weight: 600;
        color: #64748b;
        font-size: 0.85rem;
        margin-bottom: 4px;
    }

    .info-value {
        color: #1e293b;
        font-size: 1rem;
        margin-bottom: 15px;
    }

    .detail-table {
        background: #f8f9fa;
        border-radius: 8px;
        overflow: hidden;
    }

    .detail-table th {
        background: #e5e7eb;
        color: #1e293b;
        font-weight: 600;
        padding: 12px;
        font-size: 0.9rem;
    }

    .detail-table td {
        padding: 12px;
        border-bottom: 1px solid #e5e7eb;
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
</style>

<div class="row">
    <div class="col-md-6">
        <div class="card mb-3" style="border: none; border-radius: 12px; background: #f8f9fa;">
            <div class="card-body">
                <h6 class="mb-3" style="color: #1e293b; font-weight: 600;">
                    <i class="bi bi-file-text me-2" style="color: var(--primary-color);"></i>Informasi Peminjaman
                </h6>

                <div class="info-label">No. Peminjaman</div>
                <div class="info-value"><strong><?php echo htmlspecialchars($peminjaman['no_peminjaman']); ?></strong>
                </div>

                <div class="info-label">Tanggal Pinjam</div>
                <div class="info-value">
                    <i
                        class="bi bi-calendar3 me-2"></i><?php echo date('d F Y', strtotime($peminjaman['tanggal_pinjam'])); ?>
                </div>

                <div class="info-label">Tanggal Kembali</div>
                <div class="info-value">
                    <i
                        class="bi bi-calendar-check me-2"></i><?php echo date('d F Y', strtotime($peminjaman['tanggal_kembali'])); ?>
                </div>

                <div class="info-label">Status</div>
                <div class="info-value">
                    <span class="badge-status <?php echo $status_class; ?>">
                        <i
                            class="bi bi-<?php echo $status_icon; ?> me-1"></i><?php echo ucfirst($peminjaman['status']); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card mb-3" style="border: none; border-radius: 12px; background: #f8f9fa;">
            <div class="card-body">
                <h6 class="mb-3" style="color: #1e293b; font-weight: 600;">
                    <i class="bi bi-person me-2" style="color: var(--primary-color);"></i>Data Peminjam
                </h6>

                <div class="info-label">Nama Lengkap</div>
                <div class="info-value"><?php echo htmlspecialchars($peminjaman['nama_lengkap']); ?></div>

                <?php if ($peminjaman['nim']): ?>
                    <div class="info-label">NIM</div>
                    <div class="info-value"><?php echo htmlspecialchars($peminjaman['nim']); ?></div>
                <?php endif; ?>

                <?php if ($peminjaman['no_hp']): ?>
                    <div class="info-label">No. HP</div>
                    <div class="info-value">
                        <i class="bi bi-phone me-2"></i><?php echo htmlspecialchars($peminjaman['no_hp']); ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="card" style="border: none; border-radius: 12px;">
    <div class="card-header"
        style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white; border-radius: 12px 12px 0 0;">
        <h6 class="mb-0">
            <i class="bi bi-book me-2"></i>Daftar Buku yang Dipinjam (Total: <?php echo $total_buku; ?> buku)
        </h6>
    </div>
    <div class="card-body p-0">
        <table class="table detail-table mb-0">
            <thead>
                <tr>
                    <th width="5%">No</th>
                    <th>Judul Buku</th>
                    <th width="15%">ISBN</th>
                    <th width="10%">Jumlah</th>
                    <th width="25%">Keterangan</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($details)): ?>
                    <tr>
                        <td colspan="5" class="text-center text-muted py-4">Tidak ada detail buku</td>
                    </tr>
                    <?php else: foreach ($details as $idx => $d): ?>
                        <tr>
                            <td><?php echo $idx + 1; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($d['judul'] ?? '-'); ?></strong>
                            </td>
                            <td><?php echo htmlspecialchars($d['isbn'] ?? '-'); ?></td>
                            <td>
                                <span class="badge bg-primary"><?php echo (int)$d['jumlah']; ?></span>
                            </td>
                            <td>
                                <?php if (!empty($d['keterangan'])): ?>
                                    <small class="text-muted"><?php echo nl2br(htmlspecialchars($d['keterangan'])); ?></small>
                                <?php else: ?>
                                    <small class="text-muted">-</small>
                                <?php endif; ?>
                            </td>
                        </tr>
                <?php endforeach;
                endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="alert alert-info mt-3 mb-0" style="border-radius: 12px; border: none;">
    <i class="bi bi-info-circle me-2"></i>
    <strong>Info:</strong> Peminjaman ini tercatat pada tanggal
    <?php echo date('d F Y', strtotime($peminjaman['tanggal_pinjam'])); ?>.
</div>