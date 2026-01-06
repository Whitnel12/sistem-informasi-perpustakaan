<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_user();
require_once '../../config/database.php';

$userId = (int)$_SESSION['user_id'];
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

function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

$hasIsbn = table_has_column($mysqli, 'buku', 'isbn');
$selIsbn = $hasIsbn ? 'b.isbn' : "'' AS isbn";
$pkBuku = buku_pk_col($mysqli);

// Master (harus milik user)
$stmt = $mysqli->prepare("SELECT p.*, u.nama_lengkap
    FROM peminjaman p
    LEFT JOIN users u ON p.id_anggota = u.id_user
    WHERE p.id = ? AND p.id_anggota = ?");
$stmt->bind_param('ii', $id, $userId);
$stmt->execute();
$res = $stmt->get_result();
$p = $res->fetch_assoc();
$stmt->close();

if (!$p) {
    echo '<div class="alert alert-danger">Data peminjaman tidak ditemukan</div>';
    exit;
}

// Detail
$stmt = $mysqli->prepare("SELECT d.id_detail, d.jumlah, d.keterangan, b.judul, $selIsbn
    FROM detail_peminjaman d
    LEFT JOIN buku b ON d.id_buku = b.$pkBuku
    WHERE d.id_peminjaman = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$details = [];
while ($row = $res->fetch_assoc()) {
    $details[] = $row;
}
$stmt->close();

$totalBuku = 0;
foreach ($details as $d) {
    $totalBuku += (int)$d['jumlah'];
}

$today = date('Y-m-d');
$statusTampil = $p['status'];
if ($p['status'] !== 'selesai') {
    if ($p['status'] === 'terlambat' || $today > $p['tanggal_kembali']) {
        $statusTampil = 'terlambat';
    } else {
        $statusTampil = 'aktif';
    }
}

$badgeClass = $statusTampil === 'selesai' ? 'bg-success' : ($statusTampil === 'terlambat' ? 'bg-danger' : 'bg-warning text-dark');
$icon = $statusTampil === 'selesai' ? 'check-circle' : ($statusTampil === 'terlambat' ? 'exclamation-triangle' : 'hourglass-split');

$diff = (new DateTime($today))->diff(new DateTime($p['tanggal_kembali']));
$days = (int)$diff->format('%r%a');
$deadlineText = $days < 0 ? ('Terlambat ' . abs($days) . ' hari') : ('Sisa ' . $days . ' hari');
?>

<div class="row g-3">
    <div class="col-md-6">
        <div class="p-3" style="border-radius:12px; background:#f8f9fa;">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="text-muted" style="font-size:.85rem; font-weight:600;">No. Peminjaman</div>
                    <div style="font-size:1.05rem; font-weight:700; color:#1e293b;">
                        <?php echo htmlspecialchars($p['no_peminjaman']); ?>
                    </div>
                </div>
                <span class="badge <?php echo $badgeClass; ?>" style="border-radius:999px; padding:8px 12px;">
                    <i class="bi bi-<?php echo $icon; ?> me-1"></i><?php echo ucfirst($statusTampil); ?>
                </span>
            </div>

            <hr>

            <div class="row">
                <div class="col-6">
                    <div class="text-muted" style="font-size:.85rem; font-weight:600;">Tanggal Pinjam</div>
                    <div style="color:#1e293b;"><i
                            class="bi bi-calendar3 me-2"></i><?php echo htmlspecialchars($p['tanggal_pinjam']); ?></div>
                </div>
                <div class="col-6">
                    <div class="text-muted" style="font-size:.85rem; font-weight:600;">Batas Kembali</div>
                    <div style="color:#1e293b;"><i
                            class="bi bi-calendar-check me-2"></i><?php echo htmlspecialchars($p['tanggal_kembali']); ?>
                    </div>
                </div>
            </div>

            <div class="mt-3">
                <span class="badge bg-light text-dark" style="border-radius:999px;">
                    <i class="bi bi-clock me-1"></i><?php echo htmlspecialchars($deadlineText); ?>
                </span>
                <span class="badge bg-light text-dark" style="border-radius:999px;">
                    <i class="bi bi-book me-1"></i>Total <?php echo (int)$totalBuku; ?> buku
                </span>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="p-3" style="border-radius:12px; background:#f8f9fa;">
            <div class="text-muted" style="font-size:.85rem; font-weight:600;">Nama Peminjam</div>
            <div style="color:#1e293b; font-weight:700;"><i
                    class="bi bi-person me-2"></i><?php echo htmlspecialchars($p['nama_lengkap'] ?? ($_SESSION['nama_lengkap'] ?? '')); ?>
            </div>
            <div class="text-muted mt-2" style="font-size:.85rem;">Detail buku yang dipinjam:</div>
            <div class="mt-2" style="max-height:160px; overflow:auto;">
                <?php if (empty($details)): ?>
                    <div class="text-muted">Tidak ada detail buku.</div>
                <?php else: ?>
                    <ul class="list-group" style="border-radius:12px;">
                        <?php foreach ($details as $d): ?>
                            <li class="list-group-item d-flex justify-content-between align-items-start">
                                <div class="me-3">
                                    <div style="font-weight:600; color:#1e293b;">
                                        <?php echo htmlspecialchars($d['judul'] ?? '-'); ?>
                                    </div>
                                    <?php if (!empty($d['isbn'])): ?>
                                        <div class="text-muted" style="font-size:.85rem;">ISBN:
                                            <?php echo htmlspecialchars($d['isbn']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($d['keterangan'])): ?>
                                        <div class="text-muted" style="font-size:.85rem;">
                                            <?php echo nl2br(htmlspecialchars($d['keterangan'])); ?></div>
                                    <?php endif; ?>
                                </div>
                                <span class="badge bg-primary"
                                    style="border-radius:999px; padding:8px 10px;">x<?php echo (int)$d['jumlah']; ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>