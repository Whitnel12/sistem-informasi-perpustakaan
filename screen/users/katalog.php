<?php
$sessionStarted = session_status() === PHP_SESSION_ACTIVE;
if (!$sessionStarted) {
  session_start();
}
require_once '../../helpers/auth_guard.php';
auth_require_user();
require_once '../../config/database.php';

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

$q = trim((string)($_GET['q'] ?? ''));
$kategoriId = (int)($_GET['kategori'] ?? 0);
$sort = (string)($_GET['sort'] ?? 'newest');

$hasBuku = table_exists($mysqli, 'buku');
$hasKategori = table_exists($mysqli, 'kategori');
$hasPenerbit = table_exists($mysqli, 'penerbit');

$kategoriList = [];
if ($hasKategori) {
  $kr = $mysqli->query("SELECT id_kategori, nama_kategori FROM kategori ORDER BY nama_kategori ASC");
  if ($kr) $kategoriList = $kr->fetch_all(MYSQLI_ASSOC);
}

$books = [];
$error = '';
if ($hasBuku) {
  $pk = buku_pk_col($mysqli);
  $hasIsbn = table_has_column($mysqli, 'buku', 'isbn');
  $hasPenulis = table_has_column($mysqli, 'buku', 'penulis');
  $hasSinopsis = table_has_column($mysqli, 'buku', 'sinopsis');
  $hasTahun = table_has_column($mysqli, 'buku', 'tahun_terbit');
  $hasHal = table_has_column($mysqli, 'buku', 'halaman');
  $hasGambar = table_has_column($mysqli, 'buku', 'gambar');
  $hasJumlah = table_has_column($mysqli, 'buku', 'jumlah');
  $hasBukuKategoriFk = table_has_column($mysqli, 'buku', 'id_kategori');
  $hasBukuPenerbitFk = table_has_column($mysqli, 'buku', 'id_penerbit');

  // Expression variants (safe for WHERE/ORDER BY)
  $exprIsbn = $hasIsbn ? 'b.isbn' : "''";
  $exprPenulis = $hasPenulis ? 'b.penulis' : "''";
  $exprSinopsis = $hasSinopsis ? 'b.sinopsis' : "''";
  $exprTahun = $hasTahun ? 'b.tahun_terbit' : 'NULL';
  $exprHal = $hasHal ? 'b.halaman' : 'NULL';
  $exprGambar = $hasGambar ? 'b.gambar' : 'NULL';
  $exprJumlah = $hasJumlah ? 'b.jumlah' : '0';

  $joins = '';
  $exprKategori = "''";
  $exprPenerbit = "''";
  if ($hasKategori && $hasBukuKategoriFk) {
    $joins .= " LEFT JOIN kategori k ON b.id_kategori = k.id_kategori";
    $exprKategori = 'k.nama_kategori';
  }
  if ($hasPenerbit && $hasBukuPenerbitFk) {
    $joins .= " LEFT JOIN penerbit p ON b.id_penerbit = p.id_penerbit";
    $exprPenerbit = 'p.penerbit';
  }

  $where = [];
  $types = '';
  $params = [];
  if ($q !== '') {
    $like = '%' . $q . '%';
    $cond = ["b.judul LIKE ?", "$exprPenulis LIKE ?"];
    $types .= 'ss';
    $params[] = $like;
    $params[] = $like;
    if ($hasIsbn) {
      $cond[] = "$exprIsbn LIKE ?";
      $types .= 's';
      $params[] = $like;
    }
    $where[] = '(' . implode(' OR ', $cond) . ')';
  }
  if ($kategoriId > 0 && $hasBukuKategoriFk) {
    $where[] = 'b.id_kategori = ?';
    $types .= 'i';
    $params[] = $kategoriId;
  }

  $orderBy = "b.$pk DESC";
  if ($sort === 'az') $orderBy = 'b.judul ASC';
  if ($sort === 'stock') $orderBy = "$exprJumlah DESC, b.judul ASC";

  $sql = "SELECT b.$pk AS book_id, b.judul, $exprPenulis AS penulis, $exprIsbn AS isbn,
      $exprTahun AS tahun_terbit, $exprHal AS halaman, $exprJumlah AS jumlah, $exprSinopsis AS sinopsis,
      $exprGambar AS gambar, $exprKategori AS nama_kategori, $exprPenerbit AS nama_penerbit
    FROM buku b
    $joins";
  if (!empty($where)) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
  }
  $sql .= " ORDER BY $orderBy";

  $stmt = $mysqli->prepare($sql);
  if ($stmt) {
    if ($types !== '') {
      $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    if ($res) $books = $res->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
  } else {
    $error = 'Gagal memuat katalog.';
  }
}

$title = 'Katalog Buku';
ob_start();
?>
<h1 class="page-title"><i class="bi bi-grid me-2" style="color:var(--primary-color)"></i>Katalog Buku</h1>

<div class="data-card mb-4">
  <form class="row g-3 align-items-end" method="get">
    <div class="col-md-4">
      <label class="form-label">Cari judul/penulis</label>
      <input type="text" name="q" value="<?php echo htmlspecialchars($q); ?>" class="form-control search-input"
        placeholder="Contoh: Laskar Pelangi">
    </div>
    <div class="col-md-3">
      <label class="form-label">Kategori</label>
      <select class="form-select" name="kategori">
        <option value="0">Semua Kategori</option>
        <?php foreach ($kategoriList as $k): ?>
          <option value="<?php echo (int)$k['id_kategori']; ?>"
            <?php echo ((int)$k['id_kategori'] === $kategoriId) ? 'selected' : ''; ?>>
            <?php echo htmlspecialchars($k['nama_kategori']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Urutkan</label>
      <select class="form-select" name="sort">
        <option value="newest" <?php echo ($sort === 'newest') ? 'selected' : ''; ?>>Terbaru</option>
        <option value="az" <?php echo ($sort === 'az') ? 'selected' : ''; ?>>Abjad (A-Z)</option>
        <option value="stock" <?php echo ($sort === 'stock') ? 'selected' : ''; ?>>Stok Terbanyak</option>
      </select>
    </div>
    <div class="col-md-2">
      <button class="btn btn-primary-custom w-100" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
    </div>
  </form>

  <div class="d-flex justify-content-between align-items-center mt-3">
    <div class="text-muted" style="font-size:.9rem;">
      <i class="bi bi-book me-1"></i>
      Menampilkan <strong><?php echo (int)count($books); ?></strong> buku
    </div>
    <a class="btn btn-sm btn-outline-secondary" href="katalog.php"><i
        class="bi bi-arrow-counterclockwise me-1"></i>Reset</a>
  </div>
</div>

<?php if (!$hasBuku): ?>
  <div class="alert alert-warning" style="border-radius:12px; border:none;">
    <i class="bi bi-exclamation-triangle me-2"></i>
    Tabel buku belum tersedia. Silakan hubungi admin.
  </div>
<?php elseif ($error): ?>
  <div class="alert alert-danger" style="border-radius:12px; border:none;">
    <i class="bi bi-x-circle me-2"></i><?php echo htmlspecialchars($error); ?>
  </div>
<?php elseif (empty($books)): ?>
  <div class="data-card">
    <div class="text-center text-muted py-4">
      <i class="bi bi-inbox me-1"></i> Tidak ada buku yang cocok dengan filter.
    </div>
  </div>
<?php else: ?>
  <div class="row g-4">
    <?php foreach ($books as $b): ?>
      <?php
      $stok = (int)($b['jumlah'] ?? 0);
      $img = !empty($b['gambar']) ? ('../../' . ltrim((string)$b['gambar'], '/')) : '';
      $judul = (string)($b['judul'] ?? '-');
      $penulis = (string)($b['penulis'] ?? '');
      $kat = (string)($b['nama_kategori'] ?? '');
      $penerbit = (string)($b['nama_penerbit'] ?? '');
      $sinopsis = (string)($b['sinopsis'] ?? '');
      $isbn = (string)($b['isbn'] ?? '');
      $tahun = $b['tahun_terbit'] ?? '';
      $hal = $b['halaman'] ?? '';
      ?>
      <div class="col-sm-6 col-lg-3">
        <div class="card h-100"
          style="border-radius:14px; overflow:hidden; box-shadow:0 2px 10px rgba(0,0,0,.05); border:none;">
          <div style="position:relative;">
            <?php if ($img): ?>
              <img src="<?php echo htmlspecialchars($img); ?>" class="card-img-top" alt="Cover"
                style="height:180px; object-fit:cover;">
            <?php else: ?>
              <div
                style="height:180px; background:#eef2ff; display:flex; align-items:center; justify-content:center;">
                <div class="text-center" style="color:#6366f1;">
                  <i class="bi bi-book" style="font-size:2rem;"></i>
                  <div style="font-size:.85rem; font-weight:600;">Tanpa Cover</div>
                </div>
              </div>
            <?php endif; ?>
            <div style="position:absolute; left:12px; top:12px;">
              <span class="badge <?php echo ($stok > 0) ? 'bg-success' : 'bg-secondary'; ?>"
                style="border-radius:999px;">
                <?php echo ($stok > 0) ? 'Tersedia' : 'Habis'; ?>
              </span>
            </div>
          </div>
          <div class="card-body">
            <h6 class="card-title" style="color:#1e293b; font-weight:700; line-height:1.2; min-height:2.4em;">
              <?php echo htmlspecialchars($judul); ?>
            </h6>
            <div class="text-muted" style="font-size:.9rem; min-height:1.3em;">
              <?php echo htmlspecialchars($penulis ?: '-'); ?>
            </div>

            <div class="mt-2">
              <?php if ($kat): ?><span class="badge bg-light text-dark" style="border-radius:999px;"><i
                    class="bi bi-tag me-1"></i><?php echo htmlspecialchars($kat); ?></span><?php endif; ?>
            </div>

            <div class="d-flex justify-content-between align-items-center mt-3">
              <span class="badge bg-light text-dark" style="border-radius:999px;">
                <i class="bi bi-box-seam me-1"></i>Stok: <?php echo (int)$stok; ?>
              </span>
            </div>

            <div class="d-flex gap-2 mt-3">
              <button type="button" class="btn btn-sm btn-outline-secondary w-100 btn-detail"
                data-judul="<?php echo htmlspecialchars($judul, ENT_QUOTES); ?>"
                data-penulis="<?php echo htmlspecialchars($penulis, ENT_QUOTES); ?>"
                data-kategori="<?php echo htmlspecialchars($kat, ENT_QUOTES); ?>"
                data-penerbit="<?php echo htmlspecialchars($penerbit, ENT_QUOTES); ?>"
                data-isbn="<?php echo htmlspecialchars($isbn, ENT_QUOTES); ?>"
                data-tahun="<?php echo htmlspecialchars((string)$tahun, ENT_QUOTES); ?>"
                data-halaman="<?php echo htmlspecialchars((string)$hal, ENT_QUOTES); ?>"
                data-stok="<?php echo (int)$stok; ?>"
                data-status="<?php echo ($stok > 0) ? 'Tersedia' : 'Habis'; ?>"
                data-sinopsis="<?php echo htmlspecialchars($sinopsis, ENT_QUOTES); ?>"
                data-gambar="<?php echo htmlspecialchars($img, ENT_QUOTES); ?>">
                <i class="bi bi-info-circle"></i> Detail
              </button>
            </div>
          </div>
        </div>
      </div>
    <?php endforeach; ?>
  </div>

  <!-- Modal detail -->
  <div class="modal fade" id="bookDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
      <div class="modal-content" style="border-radius:16px; overflow:hidden;">
        <div class="modal-header"
          style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color:#fff;">
          <h5 class="modal-title"><i class="bi bi-book me-2"></i>Detail Buku</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
            aria-label="Close"></button>
        </div>
        <div class="modal-body" id="bookDetailBody"></div>
      </div>
    </div>
  </div>

  <script>
    (function() {
      const detailModalEl = document.getElementById('bookDetailModal');
      const detailBody = document.getElementById('bookDetailBody');

      function esc(s) {
        return String(s || '').replace(/[&<>\"']/g, (c) => ({
          '&': '&amp;',
          '<': '&lt;',
          '>': '&gt;',
          '\"': '&quot;',
          '\'': '&#39;'
        } [c]));
      }

      document.addEventListener('click', (event) => {
        const btnDetail = event.target.closest('.btn-detail');
        if (btnDetail) {
          if (!window.bootstrap || !bootstrap.Modal) return;

          const judul = btnDetail.dataset.judul || '-';
          const penulis = btnDetail.dataset.penulis || '-';
          const kategori = btnDetail.dataset.kategori || '-';
          const penerbit = btnDetail.dataset.penerbit || '-';
          const isbn = btnDetail.dataset.isbn || '-';
          const tahun = btnDetail.dataset.tahun || '-';
          const halaman = btnDetail.dataset.halaman || '-';
          const stok = btnDetail.dataset.stok || '0';
          const status = btnDetail.dataset.status || '-';
          const sinopsis = btnDetail.dataset.sinopsis || '-';
          const gambar = btnDetail.dataset.gambar || '';

          const imgHtml = gambar ?
            `<img src="${esc(gambar)}" alt="Cover" style="width:100%;max-height:240px;object-fit:cover;border-radius:12px;">` :
            `<div style="height:240px;border-radius:12px;background:#eef2ff;display:flex;align-items:center;justify-content:center;color:#6366f1;">
                 <div class="text-center"><i class="bi bi-book" style="font-size:2rem;"></i><div style="font-weight:700;">Tanpa Cover</div></div>
               </div>`;

          const badgeStatusClass = String(status).toLowerCase() === 'tersedia' ? 'bg-success' :
            'bg-secondary';
          const safeKategori = (kategori && kategori !== '-') ?
            `<span class="badge bg-light text-dark"><i class="bi bi-tag me-1"></i>${esc(kategori)}</span>` :
            '';
          const safePenerbit = (penerbit && penerbit !== '-') ?
            `<span class="badge bg-light text-dark"><i class="bi bi-building me-1"></i>${esc(penerbit)}</span>` :
            '';

          detailBody.innerHTML = `
            <div class="p-3 p-md-4">
              <div class="row g-4 align-items-start">
                <div class="col-md-5">
                  <div class="bg-white" style="border-radius:14px; overflow:hidden; box-shadow:0 2px 10px rgba(0,0,0,.06);">
                    ${imgHtml}
                  </div>
                  <div class="d-flex flex-wrap gap-2 mt-3">
                    <span class="badge ${badgeStatusClass}" style="border-radius:999px;">${esc(status)}</span>
                    <span class="badge bg-light text-dark" style="border-radius:999px;"><i class="bi bi-box-seam me-1"></i>Stok: ${esc(stok)}</span>
                  </div>
                </div>

                <div class="col-md-7">
                  <div class="mb-2">
                    <div class="fw-bold" style="font-size:1.15rem; color:#1e293b; line-height:1.25;">${esc(judul)}</div>
                    <div class="text-muted">${esc(penulis)}</div>
                  </div>

                  <div class="d-flex flex-wrap gap-2 mb-3">
                    ${safeKategori}
                    ${safePenerbit}
                  </div>

                  <div class="p-3" style="border-radius:14px; background:#f8f9fa;">
                    <div class="text-muted fw-semibold mb-2" style="font-size:.85rem;">Informasi Buku</div>
                    <div class="row g-2">
                      <div class="col-6">
                        <div class="text-muted" style="font-size:.8rem;">ISBN</div>
                        <div class="fw-semibold">${esc(isbn)}</div>
                      </div>
                      <div class="col-6">
                        <div class="text-muted" style="font-size:.8rem;">Tahun Terbit</div>
                        <div class="fw-semibold">${esc(tahun)}</div>
                      </div>
                      <div class="col-6">
                        <div class="text-muted" style="font-size:.8rem;">Jumlah Halaman</div>
                        <div class="fw-semibold">${esc(halaman)}</div>
                      </div>
                      <div class="col-6">
                        <div class="text-muted" style="font-size:.8rem;">Kategori</div>
                        <div class="fw-semibold">${esc(kategori)}</div>
                      </div>
                      <div class="col-12">
                        <div class="text-muted" style="font-size:.8rem;">Penerbit</div>
                        <div class="fw-semibold">${esc(penerbit)}</div>
                      </div>
                    </div>
                  </div>
                </div>
              </div>

              <div class="mt-4">
                <div class="text-muted fw-semibold mb-2" style="font-size:.85rem;">Sinopsis</div>
                <div class="p-3" style="border-radius:14px; background:#f8f9fa; color:#1e293b; line-height:1.6;">
                  ${esc(sinopsis).replace(/\n/g,'<br>')}
                </div>
              </div>
            </div>
          `;

          bootstrap.Modal.getOrCreateInstance(detailModalEl).show();
          return;
        }

      });
    })();
  </script>
<?php endif; ?>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>