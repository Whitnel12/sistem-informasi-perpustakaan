# Alur Peminjaman & Pengembalian (Admin + User)

Dokumen ini menjelaskan alur yang benar (sesuai implementasi yang ada di project) agar mudah dipahami.

## 1) Tabel yang terlibat

### a) `buku`

- Menyimpan data buku.
- Kolom stok dipakai: `jumlah`.

### b) `peminjaman` (header transaksi)

- 1 baris = 1 transaksi peminjaman.
- Kolom penting:
  - `id`
  - `no_peminjaman`
  - `tanggal_pinjam`
  - `tanggal_kembali` (ini adalah _batas kembali / due date_)
  - `id_anggota`
  - `status` = `aktif` | `terlambat` | `selesai`

### c) `detail_peminjaman` (detail transaksi)

- Banyak baris untuk 1 peminjaman.
- Kolom penting:
  - `id_peminjaman`
  - `id_buku`
  - `jumlah`

## 2) Definisi status (yang tampil di UI)

- **aktif**: peminjaman masih berjalan dan belum melewati `tanggal_kembali`.
- **terlambat**:
  - Secara UI, dianggap terlambat jika `CURDATE() > tanggal_kembali`.
  - Di beberapa halaman, status terlambat bisa dihitung saat tampil (walaupun DB masih `aktif`).
- **selesai**: pengembalian sudah dikonfirmasi oleh admin.

Catatan: Project saat ini belum menyimpan `tanggal_pengembalian` (tanggal real buku dikembalikan). Status `selesai` adalah penanda bahwa transaksi sudah ditutup.

## 3) Alur utama (ringkas)

1. **Admin membuat peminjaman**
2. Sistem **mengurangi stok buku**
3. User melihat peminjaman (dan status “aktif/terlambat”)
4. Saat buku benar-benar dikembalikan, **Admin mengkonfirmasi pengembalian**
5. Sistem **menambah stok buku** dan status jadi **`selesai`**

## 4) Detail alur langkah demi langkah

### A. Admin: Membuat peminjaman

**Halaman:** `screen/admin/peminjaman_new.php`

**Saat admin submit form** → diproses oleh:

- `screen/admin/peminjaman_action_new.php` (`action=add`)

Yang terjadi di database:

1. Insert ke `peminjaman` dengan `status = 'aktif'`
2. Insert satu/lebih baris ke `detail_peminjaman`
3. Update stok di `buku`:
   - `buku.jumlah = buku.jumlah - detail_peminjaman.jumlah`

Jika stok tidak cukup, transaksi dibatalkan (rollback).

### B. User: Melihat status peminjaman

**Halaman user (contoh):**

- `screen/users/peminjaman_saya.php`
- `screen/users/peminjaman_get_detail.php`

Yang ditampilkan:

- Data transaksi + due date (`tanggal_kembali`)
- Jika hari ini lewat dari due date, UI menandai sebagai **terlambat**

### C. Admin: Konfirmasi pengembalian (menutup transaksi)

Ada 2 pintu yang menuju pengembalian (keduanya hasil akhirnya sama):

1. **Menu Pengembalian**

- Halaman: `screen/admin/pengembalian.php`
- Aksi: `screen/admin/pengembalian_action.php`

2. **Tombol “Kembalikan” di halaman Peminjaman**

- Halaman: `screen/admin/peminjaman_new.php`
- Tombol membuat request `POST` langsung ke `screen/admin/pengembalian_action.php`

Yang terjadi saat pengembalian dikonfirmasi:

1. Ambil semua baris `detail_peminjaman` untuk transaksi itu
2. Tambah stok buku:
   - `buku.jumlah = buku.jumlah + detail_peminjaman.jumlah`
3. Update `peminjaman.status = 'selesai'`

Setelah ini, transaksi tidak muncul lagi di list pengembalian (karena query memfilter `status <> 'selesai'`).

## 5) Diagram alur (ASCII)

Admin buat peminjaman
↓ (insert peminjaman + detail)
↓ (stok buku berkurang)
Status: aktif
↓ (waktu berjalan)
Jika hari ini > tanggal_kembali → tampil: terlambat
↓
Admin konfirmasi pengembalian
↓ (stok buku bertambah)
↓ (status jadi selesai)
Transaksi ditutup

## 6) Catatan tentang denda

Halaman denda admin/user saat ini masih UI placeholder.

- Denda biasanya dihitung dari selisih hari keterlambatan (hari ini - tanggal_kembali).
- Jika kamu mau, kita bisa definisikan aturan denda (misal: Rp 1.000/hari/buku) dan implementasikan tabel/halaman denda agar otomatis.
