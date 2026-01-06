<?php
$sessionStarted = session_status() === PHP_SESSION_ACTIVE;
if (!$sessionStarted) {
    session_start();
}
require_once '../../helpers/auth_guard.php';
auth_require_user();

$title = 'Denda';
ob_start();
?>
<h1 class="page-title"><i class="bi bi-cash-coin me-2" style="color:var(--primary-color)"></i>Denda</h1>

<div class="data-card">
    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>No</th>
                    <th>Judul Buku</th>
                    <th>Hari Telat</th>
                    <th>Nominal</th>
                    <th>Status</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php for ($i = 1; $i <= 4; $i++): ?>
                    <tr>
                        <td><?php echo $i; ?></td>
                        <td>Judul Buku <?php echo $i; ?></td>
                        <td><span class="badge bg-light text-dark"><?php echo rand(1, 7); ?> hari</span></td>
                        <td>Rp <?php echo number_format(rand(3000, 15000), 0, ',', '.'); ?></td>
                        <td><span class="badge bg-warning text-dark">Belum</span></td>
                        <td>
                            <button class="btn btn-sm btn-outline-primary"><i class="bi bi-credit-card"></i> Bayar</button>
                        </td>
                    </tr>
                <?php endfor; ?>
            </tbody>
        </table>
    </div>
    <div class="mt-3 text-muted"><i class="bi bi-info-circle"></i> UI saja, integrasi pembayaran akan ditambahkan.</div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>