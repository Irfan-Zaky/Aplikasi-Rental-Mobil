# Demo Alur Aplikasi: Dari Login ke Fitur Utama (Customer)

Demo ini menjelaskan alur penggunaan aplikasi GoRental bagi customer dari proses login hingga mengakses fitur utama sewa mobil.

## 1. Login Customer (F001)

**Layar:** C-01 (Login) → C-02/Daftar → C-03 (jika belum punya akun) → C-04 (Dashboard)

**Alur:**
1. Customer membuka halaman login di `/customer/login`.
2. Customer mengisi **satu field** `login` dengan salah satu:
   - Email terdaftar
   - Nomor HP terdaftar  
   - Username terdaftar
3. Customer memasukkan password.
4. Sistem mencocokkan `login` ke `email`, `no_hp`, atau `username` di database.
5. Jika kredensial valid:
   - Customer dialihkan ke **dashboard customer** (`/customer/beranda`, label C-04).
   - Admin dialihkan ke dashboard admin (`/admin/dashboard`, label A-02).
6. Jika kredensial salah:
   - Menampilkan pesan: "Email/nomor HP atau password salah."
   - Tidak membedakan apakah email/HP/username atau password yang salah.

**Dashboard Customer (C-04) menampilkan:**
- Nama customer
- Ringkasan jumlah pesanan per grup (Aktif / Menunggu / Selesai)
- Pesanan terakhir
- Navigasi: Beranda / Katalog / Riwayat / Profil

---

## 2. Mencari & Memilih Mobil (F002)

**Layar:** C-05 (Katalog) → C-06 (Detail) → C-08 (Cek Ketersediaan)

**Alur:**
1. Customer membuka katalog di `/customer/katalog`.
2. Customer bisa memfilter berdasarkan:
   - Merek mobil
   - Jenis mobil (MPV/SUV, Hatchback/Sedan)
   - Harga sewa per hari
   - **Rentang tanggal sewa** (tanggal mulai + tanggal selesai)
   - Jam mulai sewa
3. Sistem menampilkan daftar mobil dengan badge status:
   - `Tersedia` — mobil bisa dipesan untuk rentang tanggal yang dipilih
   - `Disewa` — mobil sedang dipesan untuk tanggal lain (hanya badge, tidak menghalangi)
   - `Perbaikan` — mobil sedang perbaikan
   - `Nonaktif` — tidak tampil di katalog
4. Bila filter tanggal diterapkan, katalog hanya menampilkan mobil yang **dapat dipesan** untuk rentang tersebut (aturan ketersediaan: status bukan Perbaikan/Nonaktif, tidak ada rental pemblokir yang bertabrakan, dan jadwal nonaktif belum berjalan).
5. Customer menekoin mobil yang ingin disewa → dibawa ke halaman detail mobil.
6. Di halaman detail, customer memastikan tanggal dan jam mulai, lalu menekan **Pilih Mobil**.
7. Jika tanggal belum dipilih, tombol nonaktifkan dan customer diminta memilih tanggal dulu.
8. Sistem melanjutkan ke **C-08 Cek Ketersediaan**.

---

## 3. Membuat Pesanan (F004)

**Layar:** C-08 sampai C-13

**Urutan wajib:**

1. **C-08 Cek Ketersediaan:**
   - Sistem memvalidasi tanggal dan memeriksa aturan ketersediaan.
   - Jika tersedia → tampilkan hasil lalu **Lanjutkan**.
   - Jika tidak tersedia → tampilkan modal pilih tanggal lain atau ganti mobil.

2. **C-09 Syarat & Ketentuan:**
   - Customer wajib mencentang persetujuan syarat dan ketentuan.
   - Tanpa centang, tombol "Setuju & Lanjut" nonaktif (S-02).

3. **C-10 Pilih Layanan:**
   - **Dengan Sopir:** customer memasukkan alamat/titik penjemputan (`pickup_point`).
   - **Lepas Kunci:** customer memilih `Diantar` (wajib alamat) atau `Ambil di garasi` (tanpa alamat).
   - Biaya sopir dihitung: `config('rental.driver_fee_per_day') × duration` (default Rp75.000/hari).

4. **C-11 Detail Layanan:**
   - Dengan sopir: alamat penjemputan wajib diisi.
   - Lepas kunci + Diantar: alamat pengantaran wajib diisi.
   - Lepas kunci + Ambil di garasi: tanpa alamat.

5. **C-12 Data Diri & Dokumen:**
   - Nama lengkap wajib (maksimal 100 karakter).
   - Nomor HP wajib (maksimal 15 karakter).
   - **NIK wajib 16 digit angka** (dienkripsi di session).
   - Foto KTP, foto SIM, dan selfie wajib (format jpg/jpeg/png/webp, max 2048 KB).
   - Semua field ini divalidasi; bila ada yang salah, tampilkan pesan per field dan jangan lanjut.

6. **C-13 Ringkasan:**
   - Ditampilkan ringkisan lengkap:
     - Mobil, tanggal, durasi
     - Layanan (dengan sopir/lepas kunci, alamat)
     - Data penyewa
     - Subtotal (harga × durasi)
     - Biaya sopir (jika ada)
     - **Total Sewa** (subtotal + biaya sopir)
   - Customer menekan **Konfirmasi Pemesanan**.

7. Sistem membuat rental dalam satu `DB::transaction`:
   - Lock baris mobil untuk mencegah double booking.
   - Buat data `rental` dengan status `Menunggu Pembayaran`, `expires_at = now + 30 menit`, dan `trx_code`.
   - Buat `add_on` (layanan, biaya sopir, alamat).
   - Tulis `booking_history` urutan 1 (status `Menunggu Pembayaran`).
   - Session draft dihapus.
   - Customer diarahkan ke halaman **pilihan pembayaran** (C-14).

---

## 4. Melakukan Pembayaran (F005)

**Layar:** C-14 sampai C-16

**Alur:**

1. **C-14:** Tampilkan detail pesanan dan total. Customer memilih metode pembayaran:
   - **QRIS** — menggunakan Midtrans Core API (gopay).
   - **Tunai** — bayar di garasi.

2. **QRIS:**
   - Server membuat `payment` + `qris` dengan `expires_at = now + 10 menit`.
   - Tampilkan QR code, nominal, dan hitung mundur 10 menit.
   - Customer melakukan pembayaran lewat aplikasi pembayaran (GoPay).
   - Browser melakukan **polling** ke `GET /customer/pembayaran/status` setiap 3 detik.
   - Saat status berubah menjadi `Menunggu Konfirmasi` atau `Berhasil` → tampilkan "Pembayaran diterima" lalu **redirect ke dashboard** (C-04).
   - Jika hitung mundur mencapai nol dan payment masih `Menunggu Pembayaran` → pembatalan rental, tampilkan alert "Pembayaran gagal", kembali ke dashboard.

3. **Tunai:**
   - Server membuat `payment` + `cash` dengan kode unik `TNI-XXXX-XXXX`.
   - Tampilkan kode pembayaran, total, batas **3 jam** (`payment.expires_at`), dan instruksi lokasi garasi.
   - Customer datang ke garasi dan menunjukkan kode tunai kepada admin.
   - Pembayaran tidak memiliki status `Menunggu Konfirmasi`/`Menunggu Verifikasi`; payment langsung menjadi `Berhasil` saat admin konfirmasi.
   - Jika melewati 3 jam tanpa konfirmasi → pembatalan rental.

---

## 5. Konfirmasi oleh Admin (F006)

Setelah pembayaran, admin perlu mengkonfirmasi sebelum rental bisa dilanjutkan:

1. **QRIS:** Midtrans mengirim webhook → payment menjadi `Menunggu Konfirmasi`, rental menjadi `Menunggu Verifikasi`.
2. **Tunai:** Customer bayar di garasi, admin langsung konfirmasi.
3. Admin membuka halaman transaksi di `/admin/transaksi/{rental}`.
4. Admin memeriksa data dan dokumen (KTP, SIM, selfie).
5. Admin menekan **Konfirmasi Pembayaran**.
6. Sistem memperbarui:
   - `payment.status = Berhasil`, `payment.paid_at`, `payment.confirmed_by`, `payment.confirmed_at`.
   - `rental.status = Pembayaran Berhasil`, `rental.booking_code` dan `rental.invoice_number` terbit.
   - Tulis `booking_history` baru.
7. Customer bisa melihat kode booking dan invoice di halaman detail pesanan (C-18).
8. Setelah ini, scheduler `rentals:tick` akan menjalankan:
   - Saat `start_date` tiba → rental menjadi `Berjalan`, mobil menjadi `Disewa`.
   - Sewa lewat `end_date` → rental menjadi `Terlambat`.

---

## 6. Melihat Riwayat (F007)

**Layar:** C-17 (Riwayat Customer), C-18 (Detail Pesanan)

**Customer:**
- Menu Riwayat menampilkan hanya rental milik customer.
- Tab: Semua / Aktif / Selesai (grup: Aktif = Pembayaran Berhasil/Berjalan/Terlambat; Menunggu = Menunggu Pembayaran/Verifikasi; Selesai = Selesai).
- Detail menampilkan progres status, data mobil & layanan, data penyewa, rincian biaya (subtotal, biaya sopir, denda keterlambatan jika ada), total, metode pembayaran, kode booking & invoice.
- Total = `total_rental + late_fee`.

**Admin:**
- Menampilkan seluruh transaksi dengan filter pencarian.
- Ringkasan pendapatan dari payment status `Berhasil`.

---

## Kesimpulan

Alur lengkap customer:
**Login** → **Katalog & Filter** → **Pilih Mobil** → **Cek Ketersediaan** → **Syarat & Layanan** → **Data Diri & Dokumen** → **Ringkasan & Konfirmasi** → **Pilih Pembayaran (QRIS/Tunai)** → **Konfirmasi Admin** → **Selesai & Scheduler** → **Riwayat**

Semua transaksi data masuk database dalam satu `DB::transaction` untuk memastikan konsistensi, dan perubahan status hanya lewat method terpusat `Rental::transitionTo()`.