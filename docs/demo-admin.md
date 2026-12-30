# Demo Alur Aplikasi: Admin Dashboard & Fitur Utama

Demo ini menjelaskan alur penggunaan aplikasi GoRental bagi admin dari dashboard hingga fitur pengelolaan transaksi lengkap.

## 1. Login Admin dan Dashboard (F001)

**Layar:** A-01 (Login) → A-02 (Dashboard)

**Alur:**
1. Admin membuka halaman login di `/admin/login`.
2. Admin memasukkan kredensial (email/username/nomor HP dan password).
3. Sistem melakukan autentikasi melalui mekanisme yang sama dengan customer di backend.
4. Jika kredensial valid:
   - Admin dialihkan ke **dashboard admin** (`/admin/dashboard`, label A-02).
5. Jika kredensial salah:
   - Menampilkan pesan: "Email/nomor HP atau password salah."
   - Tidak membedakan penyebab kesalahan.

**Dashboard Admin (A-02) menampilkan:**
- **Total mobil** yang terdaftar di sistem.
- **Mobil Tersedia** — status `Tersedia` saat ini.
- **Mobil Disewa** — status `Disewa` (dihasilkan saat rental `Berjalan`).
- **Total pesanan** — seluruh riwayat transaksi.
- **Jumlah menunggu konfirmasi** — dari data nyata (lihat bagian 2).
- **Daftar "Pembayaran Menunggu Konfirmasi"** — menampilkan:
  - rental `Menunggu Verifikasi` dengan payment `Menunggu Konfirmasi` (QRIS).
  - rental `Menunggu Pembayaran` dengan payment `Menunggu Pembayaran` metode `Tunai` yang belum kedaluwarsa.
  - Setiap item menampilkan: kode, customer, mobil, metode pembayaran, total, status.
- **Navigasi**: Data Mobil / Pesanan / Riwayat / Logout.

---

## 2. Daftar dan Filter Transaksi (F007 - Admin View)

**Layar:** A-09 (Riwayat dengan filter)

**Alur:**
1. Admin membuka menu **Pesanan** atau **Riwayat** di dashboard.
2. Menampilkan seluruh transaksi dengan filter pencarian berikut:
   - **Mobil** — filter berdasarkan `car_id` atau nama mobil.
   - **Merek** — berdasarkan `merk` mobil.
   - **Jenis** — berdasarkan `jenis` mobil.
   - **Tanggal** — rentang tanggal sewa (`start_date` hingga `end_date`).
   - **Metode pembayaran** — `QRIS` atau `Tunai`.
   - **Status** — filter berdasarkan status rental maupun payment.
3. Sistem mencari transaksi sesuai filter dan menampilkan ringkasan.
4. Tanpa filter → menampilkan semua transaksi dengan ringkasan pendapatan dari payment status `Berhasil`.

**Ringkasan pendapatan dihitung dari:**
- Semua `payment` berstatus `Berhasil` dengan `type = Sewa`.

**Setiap item transaksi menampilkan detail (A-10):**
- Data transaksi lengkap (mobil, customer, tanggal, durasi).
- Data pembayaran dan status (payment status, expires_at).
- Denda keterlambatan bila ada.
- Riwayat status dari `booking_history` (nomor urutan, status perubahan, waktu perubahan).
- Filter tanpa hasil → "Tidak ada riwayat pemesanan untuk mobil ini."

---

## 3. Konfirmasi Pembayaran (F006)

**Layar:** A-06, A-07, A-08 (tab transaksi) → detail transaksi `{rental}`

**Alur Tunai:**
1. Admin mencari transaksi berdasarkan **kode tunai** `TNI-XXXX-XXXX` yang ditampilkan di halaman pembayaran customer.
2. Admin membuka detail transaksi `/admin/transaksi/{rental}`.
3. Admin memeriksa detail dan dokumen verifikasi (KTP, SIM, selfie) lewat route:
   - `GET /admin/transaksi/{rental}/dokumen/{jenis}` (jenis: ktp, sim, selfie)
   - File dibaca dari disk private, hanya bisa diakses admin.
4. Admin menekan **Konfirmasi Pembayaran**.
5. Sistem memperbarui dalam satu `DB::transaction`:
   - `payment.status = Berhasil`, `payment.paid_at` terisi, `payment.confirmed_by` = admin, `payment.confirmed_at` terisi.
   - `rental.status = Pembayaran Berhasil`, `rental.booking_code` dan `rental.invoice_number` terbit, `rental.invoice_issued_at` terisi.
   - Tulis `booking_history` baru dengan sequence_no berikutnya.
6. Hasil akhir:
   - Customer bisa melihat kode booking dan invoice di halaman detail pesanan.

**Alur QRIS:**
1. System sudah secara otomatis memperbarui saat webhook Midtrans diterima:
   - payment.status = `Menunggu Konfirmasi`, rental.status = `Menunggu Verifikasi`.
2. Admin melihat notifikasi di daftar "Pembayaran Menunggu Konfirmasi" di A-02/A-08.
3. Admin membuka detail transaksi, memeriksa kesesuaian pembayaran dan data dokumen.
4. Admin menekan **Konfirmasi Pembayaran** — sama seperti alur Tunai, payment menjadi `Berhasil`, rental menjadi `Pembayaran Berhasil`, kode booking & invoice terbit.

**Aturan tombol Konfirmasi (`bisaKonfirmasiPembayaran()`):**
- QRIS: valid jika `rental.status = MenungguVerifikasi` AND `payment.status = MenungguKonfirmasi`.
- Tunai: valid jika `rental.status = MenungguPembayaran` AND `payment.method = Tunai` AND `payment.status = MenungguPembayaran` AND `payment.expires_at > now()` (belum kedaluwarsa).
- Jika tidak valid → `abort(409)`, admin tidak bisa mengkonfirmasi.

---

## 4. Selesaikan Transaksi (F008)

**Layar:** A-06, A-07, A-08 (tab Penyelesaian)

**Alur:**
1. Customer mengembalikan mobil ke garasi.
2. Admin memeriksa kondisi mobil.
3. Admin mencari transaksi berdasarkan **kode booking**, lalu menekan **Selesaikan Transaksi**.
4. Sistem mengisi `returned_at = now()`.

**Hasil penyelesaian:**

**Bila `returned_at <= end_date` (tepat waktu):**
- Rental `Selesai`, mobil `Tersedia` (bila status mobil saat ini `Disewa`).
- `late_fee = 0`.
- Tanpa pembuatan payment `Denda`.
- Catatan history: "Dikembalikan tepat waktu".

**Bila `returned_at > end_date` (terlambat):**
- Muncul modal konfirmasi berisi:
  - Lama keterlambatan (menit).
  - Nominal denda yang dihitung server: `jam × rental.late_fee_per_hour` (dari snapshot `car.nominal_denda` saat rental dibuat).
- Admin memilih:
  - **Ya (Konfirmasi & Selesaikan)**:
    - Server menghitung ulang nominal denda saat konfirmasi; nilai dari form diabaikan.
    - Buat payment `type = Denda`, `method = Tunai`, `amount = late_fee`, status `Berhasil`, hanya bila `late_fee > 0`.
    - Bila `late_fee = 0`, rental tetap `Selesai` tanpa payment Denda.
    - Rental `Selesai`, mobil `Tersedia` (bila status `Disewa`).
    - Catatan history: "Dikembalikan terlambat".
  - **Tidak (Selesaikan Tanpa Denda)**:
    - Simpan `returned_at = end_date`, `late_fee = 0`, tanpa payment Denda.
    - Rental `Selesai`, mobil `Tersedia` (bila status `Disewa`).
    - Catatan history: "Dikembalikan tepat waktu (tanpa denda)".
- Kedua pilihan tidak boleh dikirim sekaligus.

**Perhitungan denda otomatis wajib** — admin tidak mengisi nominal manual.

---

## 5. Batal/Penghapusan Mobil (F003 - Admin)

**Layar:** A-03, A-04 (Edit Mobil)

**Aturan hapus:**
- **Mobil tanpa rental berstatus pemblokir** → soft delete langsung.
- **Mobil dengan rental berstatus pemblokir** → status diubah ke `Nonaktif` (tidak muncul di katalog, tidak bisa dipesan, data dipertahankan). Setelah semua rental pemblokir selesai, scheduler melakukan soft delete.
- **Riwayat transaksi** tidak pernah ikut terhapus.

**Aturan menonaktifkan lewat Edit (A-04):**
- Admin memilih status `Nonaktif` dan menentukan tanggal mulai nonaktif (tidak boleh sebelum hari ini).
- Tanggal efektif = tanggal pilihan admin, atau hari setelah `end_date` rental pemblokir terakhir jikalau ada pesanan yang melewati tanggal pilihan tersebut.
- Sebelum tanggal efektif, `car.status` belum diubah dan mobil tetap tampil serta dapat dipesan untuk tanggal sebelum efektif. Tanggal efektif disimpan di `car.nonaktif_at`.
- Bila tanggal efektif adalah hari ini, status langsung menjadi `Nonaktif`.
- Scheduler `mobils:deactivate-scheduled` mengubah status menjadi `Nonaktif` otomatis saat tanggal efektif tiba.
- Memilih status selain `Nonaktif` membatalkan jadwal (`nonaktif_at` dikosongkan).

---

## 6. Serah Terima Unit (F006 - Serah Terima)

**Layar:** A-08 (detail transaksi, tombol Serah Terima Unit)

**Alur:**
1. Tombol **Serah Terima Unit** hanya tampil bila:
   - Rental berstatus `Pembayaran Berhasil`, `Berjalan`, atau `Terlambat`.
   - Serah terima belum pernah dicatat untuk rental tersebut.
2. Admin menekan tombol dan mengonfirmasi aksi.
3. Sistem dalam satu transaksi database:
   - Menunci rental.
   - Memvalidasi status.
   - Memastikan belum ada catatan serah terima (cek dari `note = "Unit diserahkan ke customer"`).
   - Menulis satu baris `booking_history` baru dengan:
     - `sequence_no = max + 1`
     - `status` = status rental saat itu
     - `changed_by` = admin
     - `note = "Unit diserahkan ke customer"`
     - `changed_at = now()`
   - **TIDAK** mengubah `rental.status`, `car.status`, atau jadwal scheduler.
4. Perubahan `Pembayaran Berhasil → Berjalan` dan `car.status → Disewa` tetap dijalankan scheduler `rentals:tick` saat `start_date` tiba.
5. Riwayat serah terima tampil pada kartu **Riwayat Status** di A-08.

---

## 7. Logout (F009)

**Layar:** A-19 (Sidebar admin), modal S-10

**Alur:**
1. Admin memilih **Log Out** dari sidebar.
2. Sistem menampilkan konfirmasi (modal S-10).
3. Konfirmasi → sesi diakhiri (invalidate + regenerate token) dan diarahkan ke halaman login admin: `/admin/login`.
4. Batal → sesi tetap aktif.
5. Gagal → pesan "Log out gagal, silakan coba lagi."

---

## Kesimpulan

Alur lengkap admin:
**Login** → **Dashboard (A-02)** → **Pesanan/Riwayat dengan filter** → **Konfirmasi Pembayaran** (QRIS/Tunai) → **Selesaikan Transaksi** (hitung denda otomatis) → **Serah Terima Unit** (catatan audit, tidak ubah status) → **Logout**

Semua perubahan status rental wajib lewat method terpusat `Rental::transitionTo()`, dan query koneksi database selalu memakai filter dan index yang sudah didefinisikan di masing-masing model scope. Admin memiliki akses penuh ke seluruh data transaksi, dokumen verifikasi (dari disk private), dan bisa mengelola status mobil melalui fitur Nonaktif/Selesai.