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

$action = $_REQUEST['action'] ?? '';
$error = '';
$success = '';

function table_exists(mysqli $mysqli, string $table): bool
{
    $tableEsc = $mysqli->real_escape_string($table);
    $res = $mysqli->query("SHOW TABLES LIKE '$tableEsc'");
    return (bool)($res && $res->num_rows > 0);
}

function get_table_columns(mysqli $mysqli, string $table): array
{
    $cols = [];
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $res = $mysqli->query("SHOW COLUMNS FROM $tableEsc");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $cols[] = $row['Field'];
        }
    }
    return $cols;
}

function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

function rebuild_peminjaman_schema(mysqli $mysqli): void
{
    $requiredPeminjaman = ['id', 'no_peminjaman', 'tanggal_pinjam', 'tanggal_kembali', 'id_anggota', 'status'];
    $requiredDetail = ['id_detail', 'id_peminjaman', 'id_buku', 'jumlah', 'keterangan'];

    $needRebuild = false;
    if (!table_exists($mysqli, 'peminjaman') || !table_exists($mysqli, 'detail_peminjaman')) {
        $needRebuild = true;
    } else {
        $colsP = get_table_columns($mysqli, 'peminjaman');
        $colsD = get_table_columns($mysqli, 'detail_peminjaman');
        sort($colsP);
        sort($colsD);
        $rp = $requiredPeminjaman;
        $rd = $requiredDetail;
        sort($rp);
        sort($rd);
        if ($colsP !== $rp || $colsD !== $rd) {
            $needRebuild = true;
        }
    }

    if (!$needRebuild) {
        return;
    }

    $ts = date('Ymd_His');
    $mysqli->query('SET FOREIGN_KEY_CHECKS=0');

    if (table_exists($mysqli, 'detail_peminjaman')) {
        @$mysqli->query("RENAME TABLE `detail_peminjaman` TO `detail_peminjaman_legacy_$ts`");
    }
    if (table_exists($mysqli, 'peminjaman')) {
        @$mysqli->query("RENAME TABLE `peminjaman` TO `peminjaman_legacy_$ts`");
    }

    $hasUsers = table_exists($mysqli, 'users');
    $pkBuku = buku_pk_col($mysqli);
    $hasBuku = table_exists($mysqli, 'buku');

    $fkUsersSql = $hasUsers ? ",\n    CONSTRAINT `peminjaman_fk_users` FOREIGN KEY (`id_anggota`) REFERENCES `users`(`id_user`) ON DELETE CASCADE ON UPDATE CASCADE" : '';
    $mysqli->query("CREATE TABLE IF NOT EXISTS `peminjaman` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `no_peminjaman` VARCHAR(50) NOT NULL,
        `tanggal_pinjam` DATE NOT NULL,
        `tanggal_kembali` DATE NOT NULL,
        `id_anggota` INT NOT NULL,
        `status` ENUM('aktif','selesai','terlambat') NOT NULL DEFAULT 'aktif',
        UNIQUE KEY `uk_no_peminjaman` (`no_peminjaman`)$fkUsersSql
    ) ENGINE=InnoDB");

    $fkBukuSql = '';
    if ($hasBuku) {
        $fkBukuSql = ",\n    CONSTRAINT `detail_fk_buku` FOREIGN KEY (`id_buku`) REFERENCES `buku`(`$pkBuku`) ON DELETE RESTRICT ON UPDATE CASCADE";
    }
    $mysqli->query("CREATE TABLE IF NOT EXISTS `detail_peminjaman` (
        `id_detail` INT AUTO_INCREMENT PRIMARY KEY,
        `id_peminjaman` INT NOT NULL,
        `id_buku` INT NOT NULL,
        `jumlah` INT NOT NULL DEFAULT 1,
        `keterangan` TEXT,
        KEY `idx_id_peminjaman` (`id_peminjaman`),
        KEY `idx_id_buku` (`id_buku`),
        CONSTRAINT `detail_fk_peminjaman` FOREIGN KEY (`id_peminjaman`) REFERENCES `peminjaman`(`id`) ON DELETE CASCADE ON UPDATE CASCADE$fkBukuSql
    ) ENGINE=InnoDB");

    $mysqli->query('SET FOREIGN_KEY_CHECKS=1');
}

// Rebuild schema sesuai spesifikasi (1 transaksi + 1 detail)
rebuild_peminjaman_schema($mysqli);

// Helper: Generate No Peminjaman
function generateNoPeminjaman($mysqli)
{
    $prefix = 'PJM';
    $date = date('Ymd');
    $query = "SELECT no_peminjaman FROM peminjaman WHERE no_peminjaman LIKE '{$prefix}{$date}%' ORDER BY no_peminjaman DESC LIMIT 1";
    $result = $mysqli->query($query);

    if ($result && $result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $lastNo = $row['no_peminjaman'];
        $lastSeq = (int)substr($lastNo, -4);
        $newSeq = $lastSeq + 1;
    } else {
        $newSeq = 1;
    }

    return $prefix . $date . str_pad($newSeq, 4, '0', STR_PAD_LEFT);
}

function table_has_column(mysqli $mysqli, string $table, string $column): bool
{
    $tableEsc = '`' . str_replace('`', '``', $table) . '`';
    $colEsc = $mysqli->real_escape_string($column);
    $res = $mysqli->query("SHOW COLUMNS FROM $tableEsc LIKE '$colEsc'");
    return (bool)($res && $res->num_rows > 0);
}

function peminjaman_pk_col(mysqli $mysqli): string
{
    if (table_has_column($mysqli, 'peminjaman', 'id')) return 'id';
    if (table_has_column($mysqli, 'peminjaman', 'id_peminjaman')) return 'id_peminjaman';
    return 'id';
}

function detail_peminjaman_fk_col(mysqli $mysqli): string
{
    return 'id_peminjaman';
}

// CANCEL PEMINJAMAN (restore stok + hapus transaksi)
if ($action === 'cancel' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        $error = 'ID peminjaman tidak valid.';
    } else {
        $mysqli->begin_transaction();
        try {
            // Lock peminjaman
            $stmt = $mysqli->prepare("SELECT id, no_peminjaman, status FROM peminjaman WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $p = $res->fetch_assoc();
            $stmt->close();

            if (!$p) {
                throw new Exception('Peminjaman tidak ditemukan.');
            }
            if (($p['status'] ?? '') === 'selesai') {
                throw new Exception('Peminjaman sudah selesai, tidak bisa dibatalkan.');
            }

            // Ambil detail
            $stmt = $mysqli->prepare("SELECT id_buku, jumlah FROM detail_peminjaman WHERE id_peminjaman = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $details = [];
            while ($row = $res->fetch_assoc()) {
                $details[] = $row;
            }
            $stmt->close();

            // Restore stok
            $pk_buku = buku_pk_col($mysqli);
            $stmt_stok = $mysqli->prepare("UPDATE buku SET jumlah = jumlah + ? WHERE $pk_buku = ?");
            foreach ($details as $d) {
                $id_buku = (int)($d['id_buku'] ?? 0);
                $jumlah = (int)($d['jumlah'] ?? 0);
                if ($id_buku <= 0 || $jumlah <= 0) continue;
                $stmt_stok->bind_param('ii', $jumlah, $id_buku);
                if (!$stmt_stok->execute()) {
                    throw new Exception('Gagal mengembalikan stok buku: ' . $stmt_stok->error);
                }
            }
            $stmt_stok->close();

            // Hapus transaksi (detail ikut terhapus via FK ON DELETE CASCADE)
            $stmt = $mysqli->prepare("DELETE FROM peminjaman WHERE id = ?");
            $stmt->bind_param('i', $id);
            if (!$stmt->execute()) {
                throw new Exception('Gagal membatalkan peminjaman: ' . $stmt->error);
            }
            $stmt->close();

            $mysqli->commit();
            $no = $p['no_peminjaman'] ?? (string)$id;
            $success = "Peminjaman berhasil dibatalkan ($no).";
        } catch (Throwable $e) {
            $mysqli->rollback();
            $error = $e->getMessage();
        }
    }
}

// ADD PEMINJAMAN
if ($action === 'add' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_anggota = (int)($_POST['id_anggota'] ?? 0);
    $tanggal_pinjam = $_POST['tanggal_pinjam'] ?? '';
    $tanggal_kembali = $_POST['tanggal_kembali'] ?? '';
    $buku_items = $_POST['buku'] ?? [];

    // Normalisasi item buku: ambil yang valid saja (id_buku & jumlah > 0)
    $valid_items = [];
    if (is_array($buku_items)) {
        foreach ($buku_items as $item) {
            $id_buku = (int)($item['id_buku'] ?? 0);
            $jumlah = (int)($item['jumlah'] ?? 0);
            $keterangan = trim((string)($item['keterangan'] ?? ''));
            if ($id_buku <= 0 || $jumlah <= 0) {
                continue;
            }

            // Merge bila buku yang sama dipilih lebih dari sekali
            if (!isset($valid_items[$id_buku])) {
                $valid_items[$id_buku] = ['id_buku' => $id_buku, 'jumlah' => 0, 'keterangan' => ''];
            }
            $valid_items[$id_buku]['jumlah'] += $jumlah;
            if ($keterangan !== '') {
                $valid_items[$id_buku]['keterangan'] = $valid_items[$id_buku]['keterangan'] === ''
                    ? $keterangan
                    : ($valid_items[$id_buku]['keterangan'] . "; " . $keterangan);
            }
        }
    }

    // Validasi
    if ($id_anggota <= 0) {
        $error = 'Anggota wajib dipilih.';
    } elseif (empty($tanggal_pinjam) || empty($tanggal_kembali)) {
        $error = 'Tanggal pinjam dan tanggal kembali wajib diisi.';
    } elseif (empty($valid_items)) {
        $error = 'Minimal harus memilih 1 buku yang valid.';
    } elseif (strtotime($tanggal_kembali) < strtotime($tanggal_pinjam)) {
        $error = 'Tanggal kembali tidak boleh lebih awal dari tanggal pinjam.';
    } else {
        $mysqli->begin_transaction();

        try {
            // Generate nomor peminjaman
            $no_peminjaman = generateNoPeminjaman($mysqli);

            // Insert peminjaman (master)
            $stmt = $mysqli->prepare("INSERT INTO peminjaman (no_peminjaman, tanggal_pinjam, tanggal_kembali, id_anggota, status) VALUES (?, ?, ?, ?, 'aktif')");
            $stmt->bind_param('sssi', $no_peminjaman, $tanggal_pinjam, $tanggal_kembali, $id_anggota);

            if (!$stmt->execute()) {
                throw new Exception('Gagal menyimpan peminjaman: ' . $stmt->error);
            }

            $id_peminjaman = $stmt->insert_id;
            $stmt->close();

            // Insert detail & update stok
            $pk_buku = buku_pk_col($mysqli);

            $stmt_detail = $mysqli->prepare("INSERT INTO detail_peminjaman (id_peminjaman, id_buku, jumlah, keterangan) VALUES (?, ?, ?, ?)");
            // Atomic stock update: only succeed if current stock is sufficient
            $stmt_stok = $mysqli->prepare("UPDATE buku SET jumlah = jumlah - ? WHERE $pk_buku = ? AND jumlah >= ?");
            $stmt_check = $mysqli->prepare("SELECT jumlah FROM buku WHERE $pk_buku = ?");

            $inserted = 0;
            foreach ($valid_items as $item) {
                $id_buku = (int)$item['id_buku'];
                $jumlah = (int)$item['jumlah'];
                $keterangan = (string)$item['keterangan'];

                // Check stok
                $stmt_check->bind_param('i', $id_buku);
                $stmt_check->execute();
                $res = $stmt_check->get_result();
                $buku = $res->fetch_assoc();

                if (!$buku) {
                    throw new Exception("Buku dengan ID $id_buku tidak ditemukan.");
                }

                $stokSaatIni = (int)($buku['jumlah'] ?? 0);
                if ($stokSaatIni <= 0) {
                    throw new Exception('Stok buku habis. Buku tidak bisa dipinjam.');
                }
                if ($stokSaatIni < $jumlah) {
                    throw new Exception("Stok buku tidak cukup. Tersedia: {$stokSaatIni}, diminta: {$jumlah}");
                }

                // Insert detail
                $stmt_detail->bind_param('iiis', $id_peminjaman, $id_buku, $jumlah, $keterangan);
                if (!$stmt_detail->execute()) {
                    throw new Exception('Gagal menyimpan detail: ' . $stmt_detail->error);
                }

                $inserted++;

                // Update stok
                $stmt_stok->bind_param('iii', $jumlah, $id_buku, $jumlah);
                if (!$stmt_stok->execute()) {
                    throw new Exception('Gagal update stok: ' . $stmt_stok->error);
                }
                if ($stmt_stok->affected_rows <= 0) {
                    // Re-check to provide clearer message
                    $stmt_check->bind_param('i', $id_buku);
                    $stmt_check->execute();
                    $res2 = $stmt_check->get_result();
                    $buku2 = $res2->fetch_assoc();
                    $stokKini = (int)($buku2['jumlah'] ?? 0);
                    throw new Exception("Stok buku tidak cukup (stok berubah). Tersedia: {$stokKini}, diminta: {$jumlah}");
                }
            }

            if ($inserted <= 0) {
                throw new Exception('Detail peminjaman kosong. Pastikan minimal 1 buku dipilih.');
            }

            $stmt_detail->close();
            $stmt_stok->close();
            $stmt_check->close();

            $mysqli->commit();
            $success = "Peminjaman berhasil ditambahkan dengan nomor: $no_peminjaman";
        } catch (Exception $e) {
            $mysqli->rollback();
            $error = $e->getMessage();
        }
    }
}

// FINISH PEMINJAMAN
if ($action === 'finish') {
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);

    // Catatan: "selesai" harus melalui pengembalian (stok buku kembali).
    // Aksi ini dipertahankan untuk kompatibilitas tombol lama.
    if ($id <= 0) {
        $error = 'ID peminjaman tidak valid.';
    } else {
        $mysqli->begin_transaction();
        try {
            // Lock peminjaman
            $stmt = $mysqli->prepare("SELECT id, no_peminjaman, status FROM peminjaman WHERE id = ? FOR UPDATE");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $p = $res->fetch_assoc();
            $stmt->close();

            if (!$p) {
                throw new Exception('Peminjaman tidak ditemukan.');
            }
            if (($p['status'] ?? '') === 'selesai') {
                throw new Exception('Peminjaman ini sudah selesai.');
            }

            // Ambil detail peminjaman
            $stmt = $mysqli->prepare("SELECT id_buku, jumlah FROM detail_peminjaman WHERE id_peminjaman = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $details = [];
            while ($row = $res->fetch_assoc()) {
                $details[] = $row;
            }
            $stmt->close();

            // Kembalikan stok
            $pk_buku = buku_pk_col($mysqli);
            $stmt_stok = $mysqli->prepare("UPDATE buku SET jumlah = jumlah + ? WHERE $pk_buku = ?");
            foreach ($details as $d) {
                $id_buku = (int)($d['id_buku'] ?? 0);
                $jumlah = (int)($d['jumlah'] ?? 0);
                if ($id_buku <= 0 || $jumlah <= 0) continue;

                $stmt_stok->bind_param('ii', $jumlah, $id_buku);
                if (!$stmt_stok->execute()) {
                    throw new Exception('Gagal update stok buku: ' . $stmt_stok->error);
                }
            }
            $stmt_stok->close();

            // Update status peminjaman
            $stmt = $mysqli->prepare("UPDATE peminjaman SET status = 'selesai' WHERE id = ?");
            $stmt->bind_param('i', $id);
            if (!$stmt->execute()) {
                throw new Exception('Gagal menyelesaikan peminjaman: ' . $stmt->error);
            }
            $stmt->close();

            $mysqli->commit();
            $success = 'Pengembalian berhasil dikonfirmasi.';
            $redirect = 'pengembalian_new.php';
        } catch (Throwable $e) {
            $mysqli->rollback();
            $error = $e->getMessage();
            $redirect = 'pengembalian_new.php?id=' . $id;
        }
    }
}

// DELETE action
if ($action === 'delete') {
    $id = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;

    if ($id > 0) {
        try {
            $mysqli->begin_transaction();

            // Get detail peminjaman before deleting
            $stmt = $mysqli->prepare("SELECT id_buku, jumlah FROM detail_peminjaman WHERE id_peminjaman = ?");
            $stmt->bind_param('i', $id);
            $stmt->execute();
            $result = $stmt->get_result();
            $details = $result->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            // Restore book stock
            $pkBuku = buku_pk_col($mysqli);
            foreach ($details as $detail) {
                $stmt = $mysqli->prepare("UPDATE buku SET jumlah = jumlah + ? WHERE $pkBuku = ?");
                $stmt->bind_param('ii', $detail['jumlah'], $detail['id_buku']);
                if (!$stmt->execute()) {
                    throw new Exception('Gagal mengembalikan stok buku: ' . $stmt->error);
                }
                $stmt->close();
            }

            // Delete detail peminjaman
            $stmt = $mysqli->prepare("DELETE FROM detail_peminjaman WHERE id_peminjaman = ?");
            $stmt->bind_param('i', $id);
            if (!$stmt->execute()) {
                throw new Exception('Gagal menghapus detail peminjaman: ' . $stmt->error);
            }
            $stmt->close();

            // Delete peminjaman
            $stmt = $mysqli->prepare("DELETE FROM peminjaman WHERE id = ?");
            $stmt->bind_param('i', $id);
            if (!$stmt->execute()) {
                throw new Exception('Gagal menghapus peminjaman: ' . $stmt->error);
            }
            $stmt->close();

            $mysqli->commit();
            $success = 'Peminjaman berhasil dihapus dan stok buku dikembalikan.';
            $redirect = 'peminjaman_new.php';
        } catch (Throwable $e) {
            $mysqli->rollback();
            $error = $e->getMessage();
            $redirect = 'peminjaman_new.php';
        }
    } else {
        $error = 'ID peminjaman tidak valid';
        $redirect = 'peminjaman_new.php';
    }
}

// Redirect
$defaultRedirect = isset($_POST['id']) ? 'pengembalian_new.php' : 'peminjaman_new.php';
$redirect = $redirect ?? $defaultRedirect;

if (!empty($error)) {
    header('Location: ' . $redirect . (strpos($redirect, '?') !== false ? '&' : '?') . 'error=' . urlencode($error));
} elseif (!empty($success)) {
    header('Location: ' . $redirect . (strpos($redirect, '?') !== false ? '&' : '?') . 'success=' . urlencode($success));
} else {
    header('Location: ' . $redirect);
}
exit;
