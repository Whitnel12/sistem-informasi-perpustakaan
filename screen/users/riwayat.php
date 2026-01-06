<?php
$sessionStarted = session_status() === PHP_SESSION_ACTIVE;
if (!$sessionStarted) {
  session_start();
}
require_once '../../helpers/auth_guard.php';
auth_require_user();
require_once '../../config/database.php';

$userId = (int)$_SESSION['user_id'];

function table_exists(mysqli $mysqli, string $table): bool
{
  $tableEsc = $mysqli->real_escape_string($table);
  $res = $mysqli->query("SHOW TABLES LIKE '$tableEsc'");
  return (bool)($res && $res->num_rows > 0);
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
  return table_has_column($mysqli, 'buku', 'id') ? 'id' : (table_has_column($mysqli, 'buku', 'id_buku') ? 'id_buku' : 'id');
}

$title = 'Riwayat Peminjaman';
ob_start();
?>
<h1 class="page-title"><i class="bi bi-clock-history me-2" style="color:var(--primary-color)"></i>Riwayat Peminjaman</h1>

<?php if (!table_exists($mysqli, 'peminjaman') || !table_exists($mysqli, 'detail_peminjaman')): ?>
  <div class="alert alert-warning" style="border-radius:12px; border:none;">
    <i class="bi bi-exclamation-triangle me-2"></i>
    Data riwayat belum tersedia. Silakan hubungi admin.
  </div>
<?php else: ?>
  <?php
  $rows = [];
  $pkBuku = buku_pk_col($mysqli);
  $stmt = $mysqli->prepare("SELECT p.id, p.no_peminjaman, p.tanggal_pinjam, p.tanggal_kembali, p.status,
      (SELECT b.judul FROM detail_peminjaman dp LEFT JOIN buku b ON dp.id_buku = b.$pkBuku WHERE dp.id_peminjaman = p.id ORDER BY dp.id_detail ASC LIMIT 1) AS judul_utama,
      (SELECT COUNT(*) FROM detail_peminjaman dp WHERE dp.id_peminjaman = p.id) AS jumlah_item,
      (SELECT COALESCE(SUM(dp.jumlah),0) FROM detail_peminjaman dp WHERE dp.id_peminjaman = p.id) AS total_buku
    FROM peminjaman p
    WHERE p.id_anggota = ? AND p.status = 'selesai'
    ORDER BY p.tanggal_pinjam DESC, p.id DESC");
  $stmt->bind_param('i', $userId);
  $stmt->execute();
  $res = $stmt->get_result();
  if ($res) {
    $rows = $res->fetch_all(MYSQLI_ASSOC);
  }
  $stmt->close();
  ?>

  <div class="data-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <div style="font-weight:700; color:#1e293b; font-size:1.05rem;">Riwayat Selesai</div>
        <div class="text-muted" style="font-size:.9rem;">Daftar peminjaman yang sudah diselesaikan admin.</div>
      </div>
      <span class="badge bg-light text-dark">Total: <?php echo count($rows); ?></span>
    </div>

    <div class="table-responsive">
      <table class="table table-hover align-middle">
        <thead>
          <tr>
            <th width="5%">No</th>
            <th>Judul Buku</th>
            <th>Tgl Pinjam</th>
            <th>Batas Kembali</th>
            <th>Total Buku</th>
            <th>Status</th>
            <th width="12%">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($rows)): ?>
            <tr>
              <td colspan="7" class="text-center text-muted py-4">
                <i class="bi bi-inbox me-1"></i>Belum ada riwayat peminjaman.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($rows as $i => $p): ?>
              <tr>
                <td><?php echo $i + 1; ?></td>
                <td>
                  <div style="font-weight:700; color:#1e293b; "><?php echo htmlspecialchars($p['judul_utama'] ?: '-'); ?>
                    <?php
                    $jumlahItem = (int)($p['jumlah_item'] ?? 0);
                    if ($jumlahItem > 1) {
                      echo ' <span class="badge bg-light text-dark">+' . ($jumlahItem - 1) . ' lainnya</span>';
                    }
                    ?>
                  </div>
                  <div class="text-muted" style="font-size:.85rem;">No: <?php echo htmlspecialchars($p['no_peminjaman']); ?></div>
                </td>
                <td><?php echo htmlspecialchars($p['tanggal_pinjam']); ?></td>
                <td><?php echo htmlspecialchars($p['tanggal_kembali']); ?></td>
                <td><span class="badge bg-light text-dark"><?php echo (int)($p['total_buku'] ?? 0); ?> buku</span></td>
                <td><span class="badge bg-success">Selesai</span></td>
                <td>
                  <button type="button" class="btn btn-sm btn-outline-primary btn-detail" data-id="<?php echo (int)$p['id']; ?>">
                    <i class="bi bi-info-circle"></i> Detail
                  </button>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- Modal detail -->
  <div class="modal fade" id="detailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content" style="border-radius:16px; overflow:hidden;">
        <div class="modal-header" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color:#fff;">
          <h5 class="modal-title"><i class="bi bi-file-text me-2"></i>Detail Peminjaman</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
        </div>
        <div class="modal-body" id="detailModalBody">
          <div class="text-center text-muted py-4">
            <div class="spinner-border" role="status"></div>
            <div class="mt-2">Memuat...</div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <script>
    (function() {
      const modalEl = document.getElementById('detailModal');
      const modalBody = document.getElementById('detailModalBody');

      function loading() {
        modalBody.innerHTML = '<div class="text-center text-muted py-4"><div class="spinner-border" role="status"></div><div class="mt-2">Memuat...</div></div>';
      }

      document.addEventListener('click', async (event) => {
        const btn = event.target.closest('.btn-detail');
        if (!btn) return;

        const id = btn.getAttribute('data-id');
        if (!id) return;

        loading();

        if (!window.bootstrap || !bootstrap.Modal) {
          modalBody.innerHTML = '<div class="alert alert-danger" style="border-radius:12px; border:none;">Bootstrap belum siap. Coba refresh halaman.</div>';
          return;
        }

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        modal.show();

        try {
          const res = await fetch('peminjaman_get_detail.php?id=' + encodeURIComponent(id), {
            credentials: 'same-origin'
          });
          const html = await res.text();
          modalBody.innerHTML = html;
        } catch (e) {
          modalBody.innerHTML = '<div class="alert alert-danger" style="border-radius:12px; border:none;">Gagal memuat detail.</div>';
        }
      });
    })();
  </script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>