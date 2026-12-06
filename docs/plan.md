# Rencana: Fungsikan Tombol "Serah Terima Unit" sebagai Pencatat Riwayat

## 1. Latar Belakang

- Tombol **"Serah Terima Unit"** ada di `resources/views/detail-transaksi.blade.php:154-162`
  tetapi hanya `type="button"` tanpa form, route, modal, atau handler JS. Klik = tidak ada
  efek apa pun.
- Tidak ada use case serah terima di `docs/usecase_gorental.md` (F001–F009). Aksi admin yang
  tercatat hanya Konfirmasi Pembayaran (F006), Selesaikan Transaksi (F008), dan pembatalan.
- Status rental `Berjalan` dan status mobil `Disewa` saat ini **hanya** diatur scheduler
  `rentals:tick` berdasarkan `rental.start_date` (`app/Console/Commands/RentalsTickCommand.php:36-44`).
- Tabel `booking_history` bersifat append-only dan sudah dipakai untuk mencatat setiap
  perubahan status (`docs/database_gorental.md:204-216`).

## 2. Tujuan

Menggunakan tombol **"Serah Terima Unit"** untuk **mencatat satu baris riwayat serah terima**
ke `booking_history`, **tanpa** mengubah `rental.status` maupun `car.status`.

Scheduler `rentals:tick` tetap menjadi satu-satunya penentu kapan rental menjadi `Berjalan`
dan mobil menjadi `Disewa`. Tombol serah terima hanya menambah jejak audit bahwa unit sudah
diserahkan ke customer.

## 3. Perilaku yang Diusulkan

### 3.1 Kapan tombol tampil

Tombol tampil (enabled) hanya jika:

- `rental.status` termasuk `Pembayaran Berhasil`, `Berjalan`, atau `Terlambat`, dan
- belum ada riwayat serah terima untuk rental tersebut.

Selain kondisi itu, tombol disembunyikan atau ditampilkan `disabled` dengan tooltip status.

### 3.2 Saat tombol ditekan

1. Tampilkan konfirmasi memakai mekanisme yang sudah ada (`class="form-konfirmasi"` +
   `public/js/konfirmasi.js`) dengan pesan, misalnya
   "Catat serah terima unit untuk transaksi ini?".
2. Kirim `POST` ke route baru.
3. Server (dalam satu `DB::transaction`):
   - Lock rental dengan `lockForUpdate()`.
   - Validasi status rental masih termasuk status yang diizinkan; jika tidak → `409`.
   - Pastikan belum ada baris serah terima; jika sudah ada → `409` (idempoten, tidak dobel).
   - Ambil `sequence_no = max(sequence_no) + 1`.
   - Simpan `booking_history`:
     - `rental_id` = rental terkait
     - `status` = **status rental saat itu** (tidak diubah)
     - `changed_by` = `account_id` admin yang login
     - `note` = `"Unit diserahkan ke customer"`
     - `changed_at` = `now()`
   - **Tidak** memanggil `transitionTo()`.
   - **Tidak** mengubah `car.status`.
4. Redirect kembali ke detail transaksi dengan pesan sukses
   "Serah terima unit berhasil dicatat."

### 3.3 Deteksi duplikat

Karena tidak menambah kolom baru, penanda serah terima disimpan sebagai konstanta catatan
(`AdminController::CATATAN_SERAH_TERIMA = 'Unit diserahkan ke customer'`) dan dicek dengan:

```php
$rental->bookingHistories()
    ->where('note', self::CATATAN_SERAH_TERIMA)
    ->exists();
```

Trade-off: pencocokan berbasis teks catatan. Alternatif yang lebih kuat adalah menambah kolom
`rental.handover_at` (butuh migration + update `docs/database_gorental.md`), tetapi di luar
permintaan "catat history" dan tidak dipilih pada rencana ini.

### 3.4 Menampilkan riwayat

Agar pencatatan terlihat, tambahkan kartu **"Riwayat Status"** di halaman detail transaksi
(A-08, `resources/views/detail-transaksi.blade.php`), mengikuti pola yang sudah ada di
`detail-riwayat-transaksi.blade.php:106-126` (nomor, status, waktu, catatan). Data diambil dari
`$rental->bookingHistories` yang di-load di `AdminController::showTransaksi()`.

## 4. Perubahan Teknis

| Area | File | Perubahan |
|---|---|---|
| Route | `routes/web.php` | `POST /admin/transaksi/{rental}/serah-terima` → `admin.transaksi.serah-terima` |
| Controller | `app/Http/Controllers/AdminController.php` | Method `serahTerima(Request $request, Rental $rental): RedirectResponse`, konstanta catatan, helper eligibility |
| Controller | `AdminController::showTransaksi()` | Load `bookingHistories`, kirim flag `bisaSerahTerima` dan `sudahSerahTerima` |
| View | `resources/views/detail-transaksi.blade.php` | Bungkus tombol dengan `<form method="POST">`, kondisional tampil, tambah kartu Riwayat Status |
| Test | `tests/Feature/SerahTerimaTest.php` (baru) | Skenario di bawah |
| Docs | `docs/usecase_gorental.md` | Tambah use case **F010 — Serah Terima Unit** (aktor Admin, layar A-08) atau sub-bagian di F006 |
| Docs | `docs/database_gorental.md` | Tidak ada perubahan skema; tambahkan catatan bahwa serah terima dicatat sebagai baris `booking_history` tanpa perubahan status |

### 4.1 Rancangan method controller

```php
private const CATATAN_SERAH_TERIMA = 'Unit diserahkan ke customer';

public function serahTerima(Request $request, Rental $rental): RedirectResponse
{
    $admin = $request->user();

    DB::transaction(function () use ($rental, $admin): void {
        $rentalTerkunci = Rental::whereKey($rental->rental_id)->lockForUpdate()->firstOrFail();

        abort_unless(in_array($rentalTerkunci->status, [
            RentalStatus::PembayaranBerhasil,
            RentalStatus::Berjalan,
            RentalStatus::Terlambat,
        ], true), 409, 'Status transaksi ini belum bisa dicatat serah terimanya.');

        abort_if(
            $rentalTerkunci->bookingHistories()
                ->where('note', self::CATATAN_SERAH_TERIMA)
                ->exists(),
            409,
            'Serah terima transaksi ini sudah dicatat.'
        );

        $rentalTerkunci->bookingHistories()->create([
            'sequence_no' => (int) $rentalTerkunci->bookingHistories()->max('sequence_no') + 1,
            'status' => $rentalTerkunci->status,
            'changed_by' => $admin->account_id,
            'note' => self::CATATAN_SERAH_TERIMA,
            'changed_at' => now(),
        ]);
    });

    return back()->with('success', 'Serah terima unit berhasil dicatat.');
}
```

## 5. Rencana Test

File: `tests/Feature/SerahTerimaTest.php`

1. Mencatat riwayat serah terima untuk rental `Berjalan`; `rental.status` dan `car.status`
   tidak berubah; `booking_history` bertambah dengan catatan yang benar.
2. Mencatat untuk rental `Pembayaran Berhasil` (serah terima sebelum sewa berjalan).
3. Menolak (`409`) untuk `Menunggu Pembayaran`, `Menunggu Verifikasi`, `Selesai`,
   `Dibatalkan`.
4. Menolak (`409`) saat serah terima sudah pernah dicatat (tidak ada baris dobel).
5. Hanya admin yang bisa mengakses (guest → redirect login, customer → forbidden).
6. Tombol tidak tampil untuk status yang tidak memenuhi syarat dan saat sudah tercatat.
7. `sequence_no` tetap berurutan dan unik.

## 6. Keputusan yang Perlu Dikonfirmasi

1. **Serah terima sebelum `start_date`**: rencana ini mengizinkan pencatatan saat
   `Pembayaran Berhasil`, tetapi **tidak** mempercepat status menjadi `Berjalan`/`Disewa`.
   Jika bisnis ingin serah terima manual langsung memulai sewa, perlu aturan tambahan dan
   transisi `Pembayaran Berhasil → Berjalan` (state machine mengizinkan, `Rental.php:117`).
2. **Tampilan tombol**: sembunyikan vs `disabled` saat tidak memenuhi syarat.
3. **Penempatan use case di docs**: F010 baru vs sub-bagian F006.

## 7. Urutan Implementasi

1. Perbarui `docs/usecase_gorental.md` (dan catatan di `docs/database_gorental.md`).
2. Tambah route.
3. Implementasi `AdminController::serahTerima()` + flag di `showTransaksi()`.
4. Ubah `detail-transaksi.blade.php` (form tombol + kartu Riwayat Status).
5. Tambah test dan jalankan `php artisan test --compact tests/Feature/SerahTerimaTest.php`.
6. `vendor/bin/pint --dirty --format agent`.

## 8. Kriteria Selesai

- Klik "Serah Terima Unit" mencatat tepat satu baris `booking_history` dengan status rental
  saat itu, `changed_by` admin, dan catatan "Unit diserahkan ke customer".
- Tidak ada perubahan pada `rental.status`, `car.status`, maupun jadwal scheduler.
- Klik ganda tidak menghasilkan baris ganda.
- Riwayat serah terima terlihat di detail transaksi admin.
- Dokumen acuan diperbarui dan seluruh test terkait lulus.

## 9. Catatan Terpisah

Migration `2026_11_30_095738_add_nonaktif_at_to_car_table` masih **Pending** di database
`pbl-113-coba`, menyebabkan halaman katalog error `Unknown column 'nonaktif_at'`. Jalankan
`php artisan migrate` sebelum pengujian manual fitur ini.
