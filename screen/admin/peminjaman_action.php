<?php
session_start();
require_once '../../helpers/auth_guard.php';
auth_require_admin();
require_once '../../config/database.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $anggota_id = intval($_POST['anggota_id'] ?? 0);
        $buku_id = intval($_POST['buku_id'] ?? 0);
        $tgl_kembali = !empty($_POST['tgl_kembali']) ? $_POST['tgl_kembali'] : null;

        if ($anggota_id <= 0 || $buku_id <= 0) {
            $error = 'Anggota dan Buku wajib dipilih.';
        } else {
            // Ensure peminjaman table exists
            $check = $mysqli->query("SHOW TABLES LIKE 'peminjaman'");
            if ($check->num_rows == 0) {
                $create = "CREATE TABLE IF NOT EXISTS peminjaman (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    anggota_id INT NOT NULL,
                    tgl_pinjam DATE DEFAULT CURRENT_DATE,
                    tgl_kembali DATE DEFAULT NULL,
                    status TINYINT(1) DEFAULT 0,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_peminjaman_anggota (anggota_id)
                ) ENGINE=InnoDB";
                $mysqli->query($create);
            }

            // Ensure peminjaman_detail table exists
            $checkDet = $mysqli->query("SHOW TABLES LIKE 'peminjaman_detail'");
            if ($checkDet->num_rows == 0) {
                $createDet = "CREATE TABLE IF NOT EXISTS peminjaman_detail (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    peminjaman_id INT NOT NULL,
                    buku_id INT NOT NULL,
                    qty INT DEFAULT 1,
                    status_item TINYINT(1) DEFAULT 0,
                    due_date DATE DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    INDEX idx_detail_peminjaman (peminjaman_id),
                    INDEX idx_detail_buku (buku_id)
                ) ENGINE=InnoDB";
                $mysqli->query($createDet);
            }

            // Add foreign keys if not present (simple attempt)
            // Note: MySQL will error if FKs already exist; ignore errors silently
            @$mysqli->query("ALTER TABLE peminjaman ADD CONSTRAINT fk_peminjaman_anggota FOREIGN KEY (anggota_id) REFERENCES anggota(id)");
            @$mysqli->query("ALTER TABLE peminjaman_detail ADD CONSTRAINT fk_detail_peminjaman FOREIGN KEY (peminjaman_id) REFERENCES peminjaman(id)");
            @$mysqli->query("ALTER TABLE peminjaman_detail ADD CONSTRAINT fk_detail_buku FOREIGN KEY (buku_id) REFERENCES buku(id)");

            // Check book stok
            $stmt = $mysqli->prepare("SELECT stok FROM buku WHERE id = ?");
            $stmt->bind_param('i', $buku_id);
            $stmt->execute();
            $res = $stmt->get_result();
            $book = $res->fetch_assoc();
            $stmt->close();

            if (!$book) {
                $error = 'Buku tidak ditemukan.';
            } else if (intval($book['stok']) <= 0) {
                $error = 'Stok buku tidak cukup.';
            } else {
                // Insert peminjaman (header)
                $stmt = $mysqli->prepare("INSERT INTO peminjaman (anggota_id, tgl_kembali) VALUES (?, ?)");
                $stmt->bind_param('is', $anggota_id, $tgl_kembali);
                if ($stmt->execute()) {
                    $peminjaman_id = $stmt->insert_id;
                    $stmt->close();

                    // Insert detail satu buku
                    $stmtD = $mysqli->prepare("INSERT INTO peminjaman_detail (peminjaman_id, buku_id, qty, due_date) VALUES (?, ?, 1, ?)");
                    $stmtD->bind_param('iis', $peminjaman_id, $buku_id, $tgl_kembali);
                    if ($stmtD->execute()) {
                        $stmtD->close();

                        // decrement stok
                        $stmt2 = $mysqli->prepare("UPDATE buku SET stok = stok - 1 WHERE id = ?");
                        $stmt2->bind_param('i', $buku_id);
                        $stmt2->execute();
                        $stmt2->close();
                        $success = 'Peminjaman berhasil ditambahkan.';
                    } else {
                        $error = 'Gagal menambahkan detail peminjaman: ' . $stmtD->error;
                    }
                } else {
                    $error = 'Gagal menambahkan peminjaman: ' . $stmt->error;
                }
            }
        }
    }
}

// Handle return via GET
if (isset($_GET['return']) && is_numeric($_GET['return'])) {
    $id = intval($_GET['return']);
    // find loan
    $stmt = $mysqli->prepare("SELECT status FROM peminjaman WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $res = $stmt->get_result();
    $loan = $res->fetch_assoc();
    $stmt->close();

    if (!$loan) {
        $error = 'Data peminjaman tidak ditemukan.';
    } else if ($loan['status'] == 1) {
        $error = 'Peminjaman sudah dikembalikan.';
    } else {
        // mark returned (header) and increment stok per detail items
        $stmt = $mysqli->prepare("UPDATE peminjaman SET status = 1 WHERE id = ?");
        $stmt->bind_param('i', $id);
        if ($stmt->execute()) {
            $stmt->close();
            // increment stok for each detail (simple approach)
            $detRes = $mysqli->query("SELECT buku_id, qty FROM peminjaman_detail WHERE peminjaman_id = " . intval($id));
            if ($detRes) {
                while ($row = $detRes->fetch_assoc()) {
                    $buku_id = intval($row['buku_id']);
                    $qty = intval($row['qty']);
                    $up = $mysqli->prepare("UPDATE buku SET stok = stok + ? WHERE id = ?");
                    $up->bind_param('ii', $qty, $buku_id);
                    $up->execute();
                    $up->close();
                }
            }
            $success = 'Buku berhasil ditandai kembali.';
        } else {
            $error = 'Gagal memperbarui status peminjaman.';
        }
    }
}

// Redirect back
if (!empty($error)) {
    header('Location: peminjaman.php?error=' . urlencode($error));
} else if (!empty($success)) {
    header('Location: peminjaman.php?success=' . urlencode($success));
} else {
    header('Location: peminjaman.php');
}
exit();
