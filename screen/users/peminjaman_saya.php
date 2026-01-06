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

$title = 'Peminjaman Saya';
ob_start();
?>
<h1 class="page-title"><i class="bi bi-arrow-up-circle me-2" style="color:var(--primary-color)"></i>Peminjaman Saya</h1>

<?php if (!table_exists($mysqli, 'peminjaman') || !table_exists($mysqli, 'detail_peminjaman')): ?>
  <div class="alert alert-warning" style="border-radius:12px; border:none;">
    <i class="bi bi-exclamation-triangle me-2"></i>
    Data peminjaman belum tersedia. Silakan hubungi admin.
  </div>
<?php else: ?>
  <?php
  // Ringkasan
  $summary = ['aktif' => 0, 'terlambat' => 0, 'selesai' => 0];
  $stmt = $mysqli->prepare("SELECT
      SUM(CASE WHEN p.status = 'selesai' THEN 1 ELSE 0 END) AS selesai,
      SUM(CASE WHEN p.status <> 'selesai' AND (p.status = 'terlambat' OR CURDATE() > p.tanggal_kembali) THEN 1 ELSE 0 END) AS terlambat,
      SUM(CASE WHEN p.status <> 'selesai' AND NOT (p.status = 'terlambat' OR CURDATE() > p.tanggal_kembali) THEN 1 ELSE 0 END) AS aktif
    FROM peminjaman p
    WHERE p.id_anggota = ?");
  $stmt->bind_param('i', $userId);
  $stmt->execute();
  $res = $stmt->get_result();
  if ($res) {
    $row = $res->fetch_assoc();
    $summary['aktif'] = (int)($row['aktif'] ?? 0);
    $summary['terlambat'] = (int)($row['terlambat'] ?? 0);
    $summary['selesai'] = (int)($row['selesai'] ?? 0);
  }
  $stmt->close();

  // List peminjaman aktif (belum selesai)
  $peminjaman = [];
  $pkBuku = buku_pk_col($mysqli);
  $stmt = $mysqli->prepare("SELECT p.id, p.no_peminjaman, p.tanggal_pinjam, p.tanggal_kembali, p.status,
      (SELECT b.judul FROM detail_peminjaman dp LEFT JOIN buku b ON dp.id_buku = b.$pkBuku WHERE dp.id_peminjaman = p.id ORDER BY dp.id_detail ASC LIMIT 1) AS judul_utama,
      (SELECT COUNT(*) FROM detail_peminjaman dp WHERE dp.id_peminjaman = p.id) AS jumlah_item,
      (SELECT COALESCE(SUM(dp.jumlah),0) FROM detail_peminjaman dp WHERE dp.id_peminjaman = p.id) AS total_buku,
      CASE
        WHEN p.status = 'selesai' THEN 'selesai'
        WHEN p.status = 'terlambat' THEN 'terlambat'
        WHEN CURDATE() > p.tanggal_kembali THEN 'terlambat'
        ELSE 'aktif'
      END AS status_tampil,
      DATEDIFF(p.tanggal_kembali, CURDATE()) AS sisa_hari
    FROM peminjaman p
    WHERE p.id_anggota = ? AND p.status <> 'selesai'
    ORDER BY p.tanggal_pinjam DESC, p.id DESC");
  $stmt->bind_param('i', $userId);
  $stmt->execute();
  $res = $stmt->get_result();
  if ($res) {
    $peminjaman = $res->fetch_all(MYSQLI_ASSOC);
  }
  $stmt->close();
  ?>

  <div class="row g-3 mb-4">
    <div class="col-md-4">
      <div class="data-card" style="padding:18px; border-left:4px solid var(--primary-color);">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="text-muted" style="font-size:.85rem; font-weight:600;">Aktif</div>
            <div style="font-size:1.6rem; font-weight:800; color:#1e293b; line-height:1;"><?php echo (int)$summary['aktif']; ?></div>
          </div>
          <div class="user-avatar" style="width:44px; height:44px; border-radius:14px;"><i class="bi bi-hourglass-split"></i></div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="data-card" style="padding:18px; border-left:4px solid #ef4444;">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="text-muted" style="font-size:.85rem; font-weight:600;">Terlambat</div>
            <div style="font-size:1.6rem; font-weight:800; color:#1e293b; line-height:1;"><?php echo (int)$summary['terlambat']; ?></div>
          </div>
          <div class="user-avatar" style="width:44px; height:44px; border-radius:14px; background:#ef4444;"><i class="bi bi-exclamation-triangle"></i></div>
        </div>
      </div>
    </div>
    <div class="col-md-4">
      <div class="data-card" style="padding:18px; border-left:4px solid #22c55e;">
        <div class="d-flex justify-content-between align-items-center">
          <div>
            <div class="text-muted" style="font-size:.85rem; font-weight:600;">Selesai</div>
            <div style="font-size:1.6rem; font-weight:800; color:#1e293b; line-height:1;"><?php echo (int)$summary['selesai']; ?></div>
          </div>
          <div class="user-avatar" style="width:44px; height:44px; border-radius:14px; background:#22c55e;"><i class="bi bi-check-circle"></i></div>
        </div>
      </div>
    </div>
  </div>

  <div class="data-card">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div>
        <div style="font-weight:700; color:#1e293b; font-size:1.05rem;">Daftar Peminjaman Aktif</div>
        <div class="text-muted" style="font-size:.9rem;">Peminjaman yang masih berjalan (termasuk terlambat).</div>
      </div>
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
          <?php if (empty($peminjaman)): ?>
            <tr>
              <td colspan="7" class="text-center text-muted py-4">
                <i class="bi bi-inbox me-1"></i>Belum ada peminjaman aktif.
              </td>
            </tr>
          <?php else: ?>
            <?php foreach ($peminjaman as $idx => $p): ?>
              <?php
              $st = $p['status_tampil'] ?? 'aktif';
              $badge = $st === 'selesai' ? 'bg-success' : ($st === 'terlambat' ? 'bg-danger' : 'bg-warning text-dark');
              $sisa = (int)($p['sisa_hari'] ?? 0);
              $sisaLabel = $sisa < 0 ? ('Terlambat ' . abs($sisa) . ' hari') : ('Sisa ' . $sisa . ' hari');
              ?>
              <tr>
                <td><?php echo $idx + 1; ?></td>
                <td>
                  <div style="font-weight:700; color:#1e293b;">
                    <?php echo htmlspecialchars($p['judul_utama'] ?: '-'); ?>
                    <?php
                    $jumlahItem = (int)($p['jumlah_item'] ?? 0);
                    if ($jumlahItem > 1) {
                      echo ' <span class="badge bg-light text-dark">+' . ($jumlahItem - 1) . ' lainnya</span>';
                    }
                    ?>
                  </div>
                  <div class="text-muted" style="font-size:.85rem;"><i class="bi bi-clock me-1"></i><?php echo htmlspecialchars($sisaLabel); ?></div>
                </td>
                <td><?php echo htmlspecialchars($p['tanggal_pinjam']); ?></td>
                <td><?php echo htmlspecialchars($p['tanggal_kembali']); ?></td>
                <td><span class="badge bg-light text-dark"><?php echo (int)($p['total_buku'] ?? 0); ?> buku</span></td>
                <td><span class="badge <?php echo $badge; ?>"><?php echo ucfirst($st); ?></span></td>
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

  <div class="text-muted mt-3" style="font-size:.9rem;">
    <i class="bi bi-info-circle me-1"></i>
    Jika ingin pengembalian, silakan hubungi admin untuk diproses.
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