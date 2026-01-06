<?php

if (session_status() == PHP_SESSION_NONE) {
  session_start();
}

require_once '../../helpers/auth_guard.php';
auth_require_user();


// Include koneksi database
require_once '../../config/database.php';

$title = 'Profil Saya';
function column_exists(mysqli $db, string $table, string $column): bool
{
  // Use information_schema to safely check column existence with parameters
  $schema = defined('DB_NAME') ? DB_NAME : $db->query('SELECT DATABASE()')->fetch_row()[0];
  $stmt = $db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1');
  $stmt->bind_param('sss', $schema, $table, $column);
  $stmt->execute();
  $res = $stmt->get_result();
  $exists = ($res && $res->num_rows > 0);
  $stmt->close();
  return $exists;
}

$userId = (int)($_SESSION['user_id']);
$error = '';
$success = '';

// Fetch current user data
$user = [];
if ($stmt = $mysqli->prepare('SELECT id_user, username, nama_lengkap, status, nim, jkel, no_hp, alamat FROM users WHERE id_user = ?')) {
  $stmt->bind_param('i', $userId);
  if ($stmt->execute()) {
    $res = $stmt->get_result();
    if ($res && $res->num_rows === 1) {
      $user = $res->fetch_assoc();
    }
  }
  $stmt->close();
}



// Handle submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
  // Sanitize
  $nim = trim($_POST['nim'] ?? '');
  $nama = trim($_POST['nama_lengkap'] ?? '');
  $jkel = trim($_POST['jkel'] ?? '');
  $alamat = trim($_POST['alamat'] ?? '');
  $status = trim($_POST['status'] ?? '');
  $no_hp = trim($_POST['no_hp'] ?? '');

  // Validate
  $allowedStatus = ['aktif', 'nonaktif'];
  $allowedJkel = ['pria', 'wanita'];

  if ($nama === '') {
    $error = 'Nama lengkap wajib diisi.';
  } elseif (mb_strlen($nama) > 150) {
    $error = 'Nama lengkap maksimal 150 karakter.';
  } elseif ($nim !== '' && mb_strlen($nim) > 100) {
    $error = 'NIM maksimal 100 karakter.';
  } elseif ($no_hp !== '' && (mb_strlen($no_hp) > 100 || !preg_match('/^[0-9+ ]{8,20}$/', $no_hp))) {
    $error = 'No HP hanya angka/+/spasi, 8-20 digit, maksimal 100 karakter.';
  } elseif ($alamat !== '' && mb_strlen($alamat) > 100) {
    $error = 'Alamat maksimal 100 karakter.';
  } elseif ($jkel !== '' && !in_array($jkel, $allowedJkel, true)) {
    $error = 'Jenis kelamin tidak valid.';
  } elseif ($status !== '' && !in_array($status, $allowedStatus, true)) {
    $error = 'Status tidak valid.';
  }

  if ($error === '') {
    // Build dynamic update only for existing columns
    $updates = [];
    $params = [];
    $types = '';

    // Always allow updating nama_lengkap and status (these exist in base schema)
    $updates[] = 'nama_lengkap = ?';
    $params[] = $nama;
    $types .= 's';

    if ($status !== '') {
      $updates[] = 'status = ?';
      $params[] = $status;
      $types .= 's';
    }

    if (column_exists($mysqli, 'users', 'nim')) {
      $updates[] = 'nim = ?';
      $params[] = ($nim !== '' ? $nim : null);
      $types .= 's';
    }
    if (column_exists($mysqli, 'users', 'jkel')) {
      $updates[] = 'jkel = ?';
      $params[] = ($jkel !== '' ? $jkel : null);
      $types .= 's';
    }
    if (column_exists($mysqli, 'users', 'no_hp')) {
      $updates[] = 'no_hp = ?';
      $params[] = ($no_hp !== '' ? $no_hp : null);
      $types .= 's';
    }
    if (column_exists($mysqli, 'users', 'alamat')) {
      $updates[] = 'alamat = ?';
      $params[] = ($alamat !== '' ? $alamat : null);
      $types .= 's';
    }

    if (!empty($updates)) {
      $sql = 'UPDATE users SET ' . implode(', ', $updates) . ' WHERE id_user = ?';
      $stmt = $mysqli->prepare($sql);
      $types .= 'i';
      $params[] = $userId;

      // Bind dynamically
      $stmt->bind_param($types, ...$params);
      if ($stmt->execute()) {
        $success = 'Profil berhasil diperbarui.';
        // Refresh $user data
        if ($stmt2 = $mysqli->prepare('SELECT id_user, username, nama_lengkap, status, nim, jkel, no_hp, alamat FROM users WHERE id_user = ?')) {
          $stmt2->bind_param('i', $userId);
          if ($stmt2->execute()) {
            $res2 = $stmt2->get_result();
            if ($res2 && $res2->num_rows === 1) {
              $user = $res2->fetch_assoc();
            }
          }
          $stmt2->close();
        }
      } else {
        $error = 'Gagal memperbarui profil. Silakan coba lagi.';
      }
      $stmt->close();
    } else {
      $error = 'Tidak ada kolom yang bisa diperbarui pada skema saat ini.';
    }
  }
}

// Current values
$username = htmlspecialchars($_SESSION['username'] ?? 'User');
$nimVal = htmlspecialchars($user['nim'] ?? '');
$namaVal = htmlspecialchars($user['nama_lengkap'] ?? '');
$jkelVal = htmlspecialchars($user['jkel'] ?? '');
$alamatVal = htmlspecialchars($user['alamat'] ?? '');
$statusVal = htmlspecialchars($user['status'] ?? 'aktif');
$noHpVal = htmlspecialchars($user['no_hp'] ?? '');

ob_start();
?>

<h1 class="page-title">
  <i class="bi bi-person-circle me-2" style="color:var(--primary-color)"></i>
  Profil Saya
</h1>

<?php if (!empty($error)): ?>
  <div class="alert alert-danger alert-dismissible fade show" role="alert">
    <i class="bi bi-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>
<?php if (!empty($success)): ?>
  <div class="alert alert-success alert-dismissible fade show" role="alert">
    <i class="bi bi-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
  </div>
<?php endif; ?>

<div class="row g-4">
  <!-- CARD PROFIL -->
  <div class="col-lg-4">
    <div class="data-card text-center">
      <div class="user-avatar mx-auto mb-3" style="width:70px; height:70px; font-size:1.5rem">
        <?php echo strtoupper(substr($username, 0, 1)); ?>
      </div>
      <h5 style="color:#1e293b; margin-bottom:5px"><?php echo $username; ?></h5>
      <p class="text-muted mb-3">Member Perpustakaan</p>

      <div class="text-start mt-3">
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted">NIM</span><strong><?php echo $nimVal ?: '-'; ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted">Nama</span><strong><?php echo $namaVal ?: '-'; ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted">Jenis Kelamin</span><strong><?php echo $jkelVal ?: '-'; ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2 border-bottom">
          <span class="text-muted">Status</span><strong><?php echo $statusVal ?: '-'; ?></strong>
        </div>
        <div class="d-flex justify-content-between py-2">
          <span class="text-muted">No HP</span><strong><?php echo $noHpVal ?: '-'; ?></strong>
        </div>
      </div>
    </div>
  </div>

  <!-- FORM PROFIL -->
  <div class="col-lg-8">
    <div class="data-card">
      <h6 class="mb-3" style="color:#1e293b">Ubah Data Profil</h6>

      <form class="row g-3" method="post" action="">
        <div class="col-md-6">
          <label class="form-label">NIM</label>
          <input type="text" name="nim" class="form-control" placeholder="Masukkan NIM"
            value="<?php echo $nimVal; ?>">
        </div>

        <div class="col-md-6">
          <label class="form-label">Nama Lengkap</label>
          <input type="text" name="nama_lengkap" class="form-control" placeholder="Masukkan nama lengkap"
            value="<?php echo $namaVal; ?>" required>
        </div>

        <div class="col-md-6">
          <label class="form-label d-block">Jenis Kelamin</label>
          <div class="btn-group" role="group">
            <input type="radio" class="btn-check" name="jkel" id="jkP" value="pria"
              <?php echo ($jkelVal === 'pria') ? 'checked' : ''; ?>>
            <label class="btn btn-outline-primary" for="jkP"><i
                class="bi bi-gender-male me-1"></i>Pria</label>

            <input type="radio" class="btn-check" name="jkel" id="jkW" value="wanita"
              <?php echo ($jkelVal === 'wanita') ? 'checked' : ''; ?>>
            <label class="btn btn-outline-primary" for="jkW"><i
                class="bi bi-gender-female me-1"></i>Wanita</label>
          </div>
        </div>

        <div class="col-md-6">
          <label class="form-label">Status</label>
          <select name="status" class="form-select">
            <option value="">-- Pilih Status --</option>
            <option value="aktif" <?php echo ($statusVal === 'aktif') ? 'selected' : ''; ?>>Aktif</option>
            <option value="nonaktif" <?php echo ($statusVal === 'nonaktif') ? 'selected' : ''; ?>>Nonaktif
            </option>
          </select>
        </div>

        <div class="col-12">
          <label class="form-label">Alamat</label>
          <textarea name="alamat" class="form-control" rows="3"
            placeholder="Masukkan alamat lengkap"><?php echo $alamatVal; ?></textarea>
        </div>

        <div class="col-md-6">
          <label class="form-label">No HP</label>
          <input type="tel" name="no_hp" class="form-control" placeholder="08xxxxxxxxxx"
            value="<?php echo $noHpVal; ?>">
        </div>

        <div class="col-12 d-flex justify-content-end mt-2">
          <button type="submit" name="update_profile" value="1" class="btn btn-primary-custom">
            <i class="bi bi-save me-1"></i> Simpan Perubahan
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php
$content = ob_get_clean();
include __DIR__ . '/layout.php';
?>