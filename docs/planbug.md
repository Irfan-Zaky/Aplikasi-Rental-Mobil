# Plan Bug: Keterlambatan Pengembalian Membuat Dua Rental Aktif & Status Mobil Salah

## 1. Ringkasan

Sistem mengizinkan dua booking terpisah pada satu mobil (misalnya 1–3 dan 6–8) karena
pengecekan bentrok hanya dilakukan **saat booking**. Namun saat rental pertama **terlambat
dikembalikan**, rental kedua tetap dimulai otomatis oleh scheduler. Akibatnya satu mobil bisa
punya dua rental aktif sekaligus, dan status mobil (`car.status`) bisa berubah menjadi
`Tersedia` padahal masih ada rental yang berjalan.

Dokumen ini mencatat masalah, dampak, akar penyebab, dan opsi perbaikannya.

## 2. Skenario Reproduksi

Asumsi:

- Mobil yang sama punya dua rental yang sudah dibayar/dikonfirmasi (`Pembayaran Berhasil`):
  - **Rental A**: 1–3 Desember
  - **Rental B**: 6–8 Desember
- Admin **tidak menyelesaikan Rental A** sampai tanggal 6.

Timeline aktual:

| Waktu | Kejadian | Status Rental A | Status Rental B | `car.status` |
|---|---|---|---|---|
| 1 Des 00:00 | `rentals:tick` memulai A | `Berjalan` | `Pembayaran Berhasil` | `Disewa` |
| 3 Des 23:59:59 | Batas akhir A | `Berjalan` | `Pembayaran Berhasil` | `Disewa` |
| 4 Des 00:00 | `rentals:tick` menandai A terlambat | `Terlambat` | `Pembayaran Berhasil` | `Disewa` |
| 6 Des 00:00 | `rentals:tick` memulai B | `Terlambat` | **`Berjalan`** | `Disewa` |
| 6 Des (admin selesaikan A) | A selesai | `Selesai` | `Berjalan` | **`Tersedia`** ← salah |
| 8 Des 23:59:59 | Batas akhir B | `Selesai` | `Berjalan`/`Terlambat` | `Tersedia` ← salah |

Hasil yang terlihat:

- Dua rental aktif bersamaan untuk satu mobil (`Terlambat` + `Berjalan`).
- Setelah A diselesaikan, mobil ditandai `Tersedia` padahal B masih `Berjalan`.
- Dashboard admin (A-02) menghitung mobil itu sebagai `Tersedia`.
- Badge katalog menampilkan `Tersedia` padahal mobil sedang dipakai.

## 3. Perilaku yang Diharapkan

1. Satu mobil **tidak boleh** punya lebih dari satu rental aktif (`Berjalan`/`Terlambat`)
   pada waktu yang sama.
2. `car.status` harus tetap `Disewa` selama **masih ada** rental aktif, dan baru menjadi
   `Tersedia` ketika **tidak ada** rental aktif lagi (dan status bukan `Perbaikan`/`Nonaktif`).
3. Jika rental baru mau dimulai sementara rental sebelumnya masih `Terlambat`, sistem harus
   menanganinya secara eksplisit, bukan diam-diam memulai keduanya.

## 4. Akar Masalah

### 4.1 Scheduler memulai rental tanpa cek bentrok aktif

`app/Console/Commands/RentalsTickCommand.php:36-44`:

```php
if (
    $rentalTerkunci->status === RentalStatus::PembayaranBerhasil
    && $rentalTerkunci->start_date->lessThanOrEqualTo($now)
) {
    $rentalTerkunci->transitionTo(RentalStatus::Berjalan, null, 'Sewa dimulai otomatis');
}
```

Tidak ada pengecekan apakah mobil masih punya rental lain berstatus `Berjalan`/`Terlambat`.
Pengecekan bentrok hanya ada di `PemesananController::mobilTersedia()`
(`app/Http/Controllers/PemesananController.php:669-695`), yaitu saat booking dibuat — bukan
saat sewa dimulai.

### 4.2 Penyelesaian rental menimpa status mobil secara buta

`app/Models/Rental.php:149-153`:

```php
if ($status === RentalStatus::Selesai) {
    Car::whereKey($rental->car_id)
        ->where('status', CarStatus::Disewa->value)
        ->update(['status' => CarStatus::Tersedia->value]);
}
```

Tidak ada pengecekan apakah masih ada rental aktif lain. Jika rental A diselesaikan setelah
rental B berjalan, mobil langsung di-set `Tersedia` meskipun B masih aktif.

### 4.3 `car.status` adalah cache, bukan sumber kebenaran

`car.status` disimpan sebagai salinan keadaan rental. Karena itu ia mudah melenceng ketika
ada event yang tidak memperhitungkan rental lain. Dokumen acuan
(`docs/usecase_gorental.md:52-53`) hanya menyebut:

- Rental `Berjalan` → mobil `Disewa`.
- Rental `Selesai` → mobil `Tersedia` (bila status saat itu `Disewa`).

Aturan itu tidak mengatur kasus dua rental aktif.

### 4.4 Faktor pendukung: scheduler tidak selalu jalan

`composer run dev` hanya menjalankan `serve`, `queue:listen`, dan `vite` — **tidak** ada
`schedule:work` (lihat `php artisan dev:list`). Di lokal, `rentals:tick` tidak berjalan
otomatis sehingga status mobil makin mudah tidak sinkron. Di produksi perlu cron
`* * * * * php artisan schedule:run`. Ini bukan penyebab utama bug, tetapi memperbesar
kemungkinan data melenceng.

## 5. Dampak

| Area | Dampak |
|---|---|
| Operasional | Satu unit bisa "disewakan" ke dua customer pada periode yang sama |
| Dashboard A-02 | Angka `Disewa`/`Tersedia` tidak akurat (`AdminController.php:37`) |
| Katalog | Badge mobil salah (`katalog.blade.php:290`); customer bisa bingung |
| Data | `booking_history` mencatat dua rental aktif tanpa penanda konflik |
| Kepercayaan | Admin tidak diberi peringatan saat terjadi bentrok |

## 6. Opsi Perbaikan

### Opsi A — Cegah rental baru dimulai saat masih ada rental aktif (wajib)

Di `RentalsTickCommand`, sebelum transisi `Pembayaran Berhasil → Berjalan`, cek apakah mobil
masih punya rental lain berstatus `Berjalan`/`Terlambat`:

```php
$masihAktif = Rental::query()
    ->where('car_id', $rentalTerkunci->car_id)
    ->whereKeyNot($rentalTerkunci->rental_id)
    ->whereIn('status', [RentalStatus::Berjalan->value, RentalStatus::Terlambat->value])
    ->exists();

if ($masihAktif) {
    // jangan mulai; catat/beri sinyal agar admin menyelesaikan rental sebelumnya
    return;
}
```

Keputusan bisnis yang perlu disepakati: apakah rental baru **ditahan** (tetap
`Pembayaran Berhasil` + notifikasi admin) atau tetap dimulai dengan penanda konflik. Menahan
lebih aman secara operasional, tetapi butuh mekanisme pemberitahuan agar tidak menggantung.

### Opsi B — Rekonsiliasi status mobil (wajib)

Ganti update status mobil yang buta dengan perhitungan ulang berdasarkan rental aktif. Contoh
service/helper:

```php
public function sinkronkanStatus(Car $mobil): void
{
    $adaAktif = Rental::where('car_id', $mobil->car_id)
        ->whereIn('status', [RentalStatus::Berjalan->value, RentalStatus::Terlambat->value])
        ->exists();

    if ($adaAktif) {
        $mobil->update(['status' => CarStatus::Disewa->value]);
    } elseif ($mobil->status === CarStatus::Disewa->value) {
        $mobil->update(['status' => CarStatus::Tersedia->value]);
    }
}
```

Dipanggil setelah `Berjalan`, setelah `Selesai`, dan bisa juga oleh command rekonsiliasi
berkala. Ini juga menyembuhkan data yang sudah terlanjur salah.

### Opsi C — `Disewa` dihitung saat dibaca (opsional, perubahan besar)

Hentikan penyimpanan `Disewa` di `car.status`; badge katalog dan dashboard menghitung dari
rental aktif. Satu sumber kebenaran, tetapi mengubah controller, view, dashboard, test, dan
dokumen. Cocok jika ingin menghapus seluruh kelas bug drift, bukan hanya kasus keterlambatan.

Rekomendasi: **Opsi A + Opsi B**, dengan Opsi C dipertimbangkan terpisah.

## 7. Rencana Test

Tambahkan test di `tests/Feature/SchedulerCommandTest.php`:

1. Rental B **tidak** dimulai saat rental A masih `Terlambat` (Opsi A).
2. Menyelesaikan rental A saat rental B `Berjalan` **tidak** mengubah mobil menjadi
   `Tersedia`; mobil tetap `Disewa` (Opsi B).
3. Menyelesaikan rental terakhir mengubah mobil `Disewa` → `Tersedia`.
4. Command rekonsiliasi memperbaiki mobil yang salah status karena data lama.
5. Tidak ada dua rental `Berjalan`/`Terlambat` untuk satu mobil setelah scheduler dijalankan
   berulang kali.

## 8. Dokumen yang Perlu Diperbarui

- `docs/usecase_gorental.md`
  - 2.3 Status mobil: aturan `Selesai` hanya mengubah ke `Tersedia` bila tidak ada rental
    aktif lain.
  - 3.1 Ketersediaan: tambahkan aturan saat sewa dimulai, bukan hanya saat booking.
  - 3.6 Scheduler: perilaku `rentals:tick` saat masih ada rental `Terlambat`.
  - F008: penyelesaian transaksi tidak boleh menimpa status mobil yang masih dipakai rental
    lain.
- `docs/database_gorental.md`: tidak perlu perubahan skema bila memilih Opsi A + B.

## 9. Catatan Terpisah

Migration `2026_11_30_095738_add_nonaktif_at_to_car_table` masih **Pending** di database
`pbl-113-coba`, sehingga halaman katalog error `Unknown column 'nonaktif_at'`. Jalankan
`php artisan migrate` sebelum menguji perbaikan ini secara manual.
