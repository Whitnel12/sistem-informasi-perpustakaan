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

$error = '';
$success = '';

function buku_pk_col(mysqli $mysqli): string
{
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id'");
    if ($res && $res->num_rows > 0) return 'id';
    $res = $mysqli->query("SHOW COLUMNS FROM buku LIKE 'id_buku'");
    if ($res && $res->num_rows > 0) return 'id_buku';
    return 'id';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_peminjaman = (int)($_POST['id_peminjaman'] ?? 0);
    $id_anggota = (int)($_POST['id_anggota'] ?? 0);
    $tanggal_pinjam = $_POST['tanggal_pinjam'] ?? '';
    $tanggal_kembali = $_POST['tanggal_kembali'] ?? '';
    $buku_items = $_POST['buku'] ?? [];

    if ($id_peminjaman <= 0) {
        $error = 'ID peminjaman tidak valid';
    } elseif ($id_anggota <= 0) {
        $error = 'Anggota harus dipilih';
    } elseif (empty($tanggal_pinjam) || empty($tanggal_kembali)) {
        $error = 'Tanggal pinjam dan kembali harus diisi';
    } elseif (empty($buku_items)) {
        $error = 'Minimal harus ada 1 buku';
    } else {
        try {
            $mysqli->begin_transaction();
            $pkBuku = buku_pk_col($mysqli);

            // Get current detail peminjaman
            $stmt = $mysqli->prepare("SELECT id_detail, id_buku, jumlah FROM detail_peminjaman WHERE id_peminjaman = ?");
            $stmt->bind_param('i', $id_peminjaman);
            $stmt->execute();
            $current_details = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();

            // Restore stock for current details
            foreach ($current_details as $detail) {
                $stmt = $mysqli->prepare("UPDATE buku SET jumlah = jumlah + ? WHERE $pkBuku = ?");
                $stmt->bind_param('ii', $detail['jumlah'], $detail['id_buku']);
                $stmt->execute();
                $stmt->close();
            }

            // Delete current details
            $stmt = $mysqli->prepare("DELETE FROM detail_peminjaman WHERE id_peminjaman = ?");
            $stmt->bind_param('i', $id_peminjaman);
            $stmt->execute();
            $stmt->close();

            // Update peminjaman
            $stmt = $mysqli->prepare("UPDATE peminjaman SET id_anggota = ?, tanggal_pinjam = ?, tanggal_kembali = ? WHERE id = ?");
            $stmt->bind_param('issi', $id_anggota, $tanggal_pinjam, $tanggal_kembali, $id_peminjaman);
            if (!$stmt->execute()) {
                throw new Exception('Gagal mengupdate peminjaman: ' . $stmt->error);
            }
            $stmt->close();

            // Insert new details and update stock
            $stmt_detail = $mysqli->prepare("INSERT INTO detail_peminjaman (id_peminjaman, id_buku, jumlah, keterangan) VALUES (?, ?, ?, ?)");
            $stmt_stock = $mysqli->prepare("UPDATE buku SET jumlah = jumlah - ? WHERE $pkBuku = ?");
            $stmt_check = $mysqli->prepare("SELECT jumlah FROM buku WHERE $pkBuku = ?");

            foreach ($buku_items as $item) {
                $id_buku = (int)($item['id_buku'] ?? 0);
                $jumlah = (int)($item['jumlah'] ?? 0);
                $keterangan = trim((string)($item['keterangan'] ?? ''));

                if ($id_buku <= 0 || $jumlah <= 0) {
                    continue;
                }

                // Check stock availability
                $stmt_check->bind_param('i', $id_buku);
                $stmt_check->execute();
                $result = $stmt_check->get_result();
                $buku_data = $result->fetch_assoc();

                if (!$buku_data) {
                    throw new Exception("Buku dengan ID $id_buku tidak ditemukan");
                }

                if ($buku_data['jumlah'] < $jumlah) {
                    throw new Exception("Stok buku tidak mencukupi. Tersedia: {$buku_data['jumlah']}, Diminta: $jumlah");
                }

                // Insert detail
                $stmt_detail->bind_param('iiis', $id_peminjaman, $id_buku, $jumlah, $keterangan);
                if (!$stmt_detail->execute()) {
                    throw new Exception('Gagal menambahkan detail buku: ' . $stmt_detail->error);
                }

                // Update stock
                $stmt_stock->bind_param('ii', $jumlah, $id_buku);
                if (!$stmt_stock->execute()) {
                    throw new Exception('Gagal mengupdate stok buku: ' . $stmt_stock->error);
                }
            }

            $stmt_detail->close();
            $stmt_stock->close();
            $stmt_check->close();

            $mysqli->commit();
            $success = 'Peminjaman berhasil diperbarui';
            header('Location: peminjaman_new.php?success=' . urlencode($success));
            exit;
        } catch (Throwable $e) {
            $mysqli->rollback();
            $error = $e->getMessage();
            header('Location: peminjaman_new.php?error=' . urlencode($error));
            exit;
        }
    }
}

// Redirect back if not POST
header('Location: peminjaman_new.php' . (!empty($error) ? '?error=' . urlencode($error) : ''));
exit;
