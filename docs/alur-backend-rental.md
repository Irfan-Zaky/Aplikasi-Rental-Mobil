# Alur Backend GoRental: dari Filter Jadwal sampai Menunggu Konfirmasi Admin

Dokumen ini menjelaskan alur kode backend aplikasi rental mobil **GoRental** untuk pembaca yang baru pertama kali memakai Laravel. Fokusnya: apa yang terjadi di server saat customer memilih tanggal, melihat card mobil, memilih mobil, membuat pesanan, membayar, sampai pesanan menunggu konfirmasi admin.

> **Catatan penting:** dokumen ini adalah **penjelasan kode**, bukan acuan perilaku resmi. Acuan perilaku tetap `docs/usecase_gorental.md`, dan acuan nama tabel/kolom/enum tetap `docs/database_gorental.md`.

---

## 1. Ringkasan dalam 30 detik

1. Customer membuka katalog dan memilih rentang tanggal.
2. Server mencari rental lain yang tanggalnya beririsan dan masih memblokir mobil.
3. Mobil yang terbooking **tetap tampil** di katalog, tetapi mendapat badge `Disewa` dan tombol pilihnya dinonaktifkan.
4. Customer memilih mobil, lalu server mengecek ketersediaan untuk tanggal yang sudah dipilih sekali lagi.
5. Data pemesanan disimpan dulu di **session draft** (belum masuk database): tanggal, layanan, data diri, dan path dokumen.
6. Saat customer menekan **Konfirmasi Pemesanan**, server membuat `rental` + `add_on` + `booking_history` dalam satu transaksi database.
7. Customer memilih QRIS atau Tunai. Server membuat `payment` dan `qris`/`cash`.
8. QRIS: pembayaran masuk lewat webhook Midtrans, lalu payment menjadi `Menunggu Konfirmasi` dan rental `Menunggu Verifikasi`.
9. Tunai: payment tetap `Menunggu Pembayaran`; customer datang ke garasi dan admin mengonfirmasi.
10. Admin memeriksa dokumen lalu menekan **Konfirmasi Pembayaran**. Payment menjadi `Berhasil`, rental `Pembayaran Berhasil`, kode booking dan invoice terbit.
11. Saat `start_date` tiba, scheduler mengubah rental menjadi `Berjalan` dan mobil menjadi `Disewa`.

Inti yang sering membingungkan:

- **Pembayaran QRIS diterima gateway bukan berarti sudah final.** Statusnya masih `Menunggu Konfirmasi` dan menunggu admin.
- **Tunai tidak punya status `Menunggu Verifikasi`.** Tunai menunggu admin langsung dari `Menunggu Pembayaran`.
- **Kode booking dan invoice belum dibuat saat customer checkout.** Keduanya baru dibuat saat admin mengonfirmasi pembayaran.
- **Browser tidak pernah menetapkan pembayaran berhasil.** Browser hanya polling status ke server; perubahan status dilakukan webhook, scheduler, atau admin.

---

## 2. Gambaran arsitektur Laravel yang dipakai

Alur request sederhananya:

```mermaid
flowchart LR
    A[Browser] --> B[routes/web.php]
    B --> C[Middleware<br/>auth / customer / admin]
    C --> D[Controller]
    D --> E[Model & Query Scope]
    D --> F[Service]
    E --> G[(Database MySQL)]
    F --> G
    D --> H[Blade View atau JSON]
    H --> A
```

Penjelasan tiap lapisan:

| Lapisan | Contoh di proyek ini | Tugas |
|---|---|---|
| Route | `routes/web.php` | Menentukan URL mana yang memanggil controller/method apa. |
| Middleware | `auth`, `customer`, `admin` | Menjaga halaman hanya bisa diakses tamu, customer, atau admin. |
| Controller | `PemesananController`, `KatalogController`, `AdminController` | Menerima request, memvalidasi, memanggil model/service, lalu mengembalikan view atau redirect. |
| Model | `Car`, `Rental`, `Payment`, `AddOn`, `BookingHistory` | Mewakili tabel dan relasi database. |
| Query Scope | `Car::tampilDiKatalog()`, `Car::tersediaUntuk()`, `Rental::pemblokir()` | Menyimpan aturan query agar tidak ditulis berulang dan konsisten. |
| Service | `MidtransClient`, `PaymentStatusUpdater`, `PaymentExpiryService` | Logika yang tidak cocok ditaruh di controller, misalnya integrasi Midtrans atau kedaluwarsa. |
| View | file `resources/views/customer/*.blade.php` | Menampilkan HTML. Logika badge dan tombol ada di sini. |
| Enum | `RentalStatus`, `PaymentStatus`, `CarStatus` | Menjaga nilai status tetap baku, misalnya `Menunggu Pembayaran`. |
| Scheduler | `bootstrap/app.php` + `app/Console/Commands` | Menjalankan tugas otomatis tiap menit/harian. |

### Peta file utama

| Kebutuhan | File |
|---|---|
| Semua route customer dan admin | `routes/web.php` |
| Middleware, jadwal scheduler, pengecualian CSRF webhook | `bootstrap/app.php` |
| Katalog dan filter tanggal | `app/Http/Controllers/KatalogController.php` |
| Seluruh alur pemesanan customer | `app/Http/Controllers/PemesananController.php` |
| Aturan mobil tampil dan tersedia | `app/Models/Car.php` |
| Aturan rental beririsan dan pemblokir | `app/Models/Rental.php` |
| Perubahan status rental terpusat | method `transitionTo()` di `app/Models/Rental.php` |
| Webhook QRIS | `app/Http/Controllers/Webhooks/QrisWebhookController.php` |
| Perubahan status dari webhook | `app/Services/Payment/PaymentStatusUpdater.php` |
| Pembatalan karena kedaluwarsa | `app/Services/Payment/PaymentExpiryService.php` |
| Charge/status Midtrans | `app/Services/Midtrans/MidtransClient.php` |
| Konfirmasi pembayaran admin | `app/Http/Controllers/AdminController.php` |
| Konfigurasi biaya dan batas waktu | `config/rental.php` |
| Konfigurasi Midtrans | `config/midtrans.php` |
| Scheduler tiap menit | `bootstrap/app.php` dan `app/Console/Commands/*` |
| Tampilan customer | `resources/views/customer/*.blade.php` |

---

## 3. Data yang terlibat

Relasi inti:

```mermaid
erDiagram
    account ||--o{ rental : "memesan"
    car ||--o{ rental : "disewa"
    car ||--o{ car_photo : "punya foto"
    rental ||--|| add_on : "punya layanan"
    rental ||--o{ payment : "punya pembayaran"
    payment ||--o| qris : "jika QRIS"
    payment ||--o| cash : "jika Tunai"
    rental ||--o{ booking_history : "punya riwayat status"
    account ||--o{ payment : "mengonfirmasi"
    account ||--o{ booking_history : "mengubah"
```

Tabel yang paling penting untuk alur ini:

| Tabel | Peran dalam alur |
|---|---|
| `car` | Menyimpan mobil, harga per hari, status operasional, dan `nonaktif_at`. |
| `rental` | Data pesanan: tanggal, durasi, harga snapshot, data penyewa, status, kode booking, invoice. |
| `add_on` | Detail layanan: dengan sopir/lepas kunci, alamat, biaya sopir. |
| `payment` | Pembayaran sewa atau denda, metode, nominal, status, batas waktu. |
| `qris` | Referensi QR Midtrans (`qr_ref`), URL QR, payload terakhir. |
| `cash` | Kode pembayaran tunai `TNI-XXXX-XXXX`. |
| `booking_history` | Jejak audit setiap perubahan status rental. Append-only. |
| `car_photo` | Foto mobil; foto utama dipakai card katalog. |

Status rental (`RentalStatus`):

```text
Menunggu Pembayaran
Menunggu Verifikasi
Pembayaran Berhasil
Berjalan
Terlambat
Selesai
Dibatalkan
```

Status payment (`PaymentStatus`):

```text
Menunggu Pembayaran
Menunggu Konfirmasi
Berhasil
Gagal
Kadaluarsa
```

Status mobil (`CarStatus`):

```text
Tersedia
Disewa
Perbaikan
Nonaktif
```

Status mobil dan status rental adalah dua hal berbeda. Rental `Berjalan` membuat mobil `Disewa`; rental `Selesai` mengembalikan mobil ke `Tersedia` bila statusnya masih `Disewa`.

---

## 4. Alur lengkap langkah demi langkah

### 4.1 C-05 Katalog: filter tanggal dan card mobil

**Route:** `GET /customer/katalog`
**Controller:** `KatalogController@index`
**Middleware:** `auth` + `customer`

Parameter filter yang dibaca:

- `keyword`
- `merk`
- `jenis`
- `status`
- `harga_min`, `harga_max`
- `tanggal_mulai`, `tanggal_selesai`

Alur di controller:

1. Ambil semua input filter dari query string.
2. Parse rentang tanggal lewat `rentangTanggal()`.
3. Mulai query mobil dengan `Car::query()->tampilDiKatalog()`.
4. Tambahkan filter keyword, merek, jenis, status, dan harga.
5. Ambil daftar mobil.
6. Cari mobil yang terbooking pada rentang tanggal lewat `carIdsTerboking()`.
7. Kirim `$cars` dan `$carIdsTerboking` ke view `customer.katalog`.

#### Scope `tampilDiKatalog()`

```php
// app/Models/Car.php
$query->where('status', '!=', CarStatus::Nonaktif->value)
    ->where(function (Builder $query): void {
        $query->whereNull('nonaktif_at')
            ->orWhere('nonaktif_at', '>', now());
    });
```

Artinya:

- Mobil `Nonaktif` tidak tampil.
- Mobil dengan jadwal nonaktif (`nonaktif_at`) masih tampil **sampai tanggal efektifnya tiba**.
- Soft delete otomatis tidak ikut karena model memakai `SoftDeletes`.

#### Scope `tersediaUntuk()`

Dipakai saat mengecek satu mobil untuk rentang tanggal:

```php
// app/Models/Car.php
$query->whereNotIn('status', [CarStatus::Perbaikan->value, CarStatus::Nonaktif->value])
    ->where(function (Builder $query) use ($selesai): void {
        $query->whereNull('nonaktif_at')
            ->orWhere('nonaktif_at', '>', $selesai);
    })
    ->whereDoesntHave('rentals', function (Builder $query) use ($mulai, $selesai): void {
        $query->beririsan($mulai, $selesai)->pemblokir();
    });
```

Tiga syarat ketersediaan:

1. Status mobil bukan `Perbaikan` atau `Nonaktif`.
2. `nonaktif_at` kosong atau jadwal nonaktifnya masih setelah tanggal selesai sewa.
3. Tidak ada rental pemblokir yang tanggalnya beririsan.

#### Scope `beririsan()` dan `pemblokir()`

```php
// Rental yang tanggalnya beririsan dengan rentang [mulai, selesai]
$query->where('start_date', '<=', $selesai)
    ->where('end_date', '>=', $mulai);
```

Rental dianggap memblokir bila statusnya:

- `Menunggu Verifikasi`
- `Pembayaran Berhasil`
- `Berjalan`
- `Terlambat`
- `Menunggu Pembayaran`, **hanya bila `expires_at > now()`**

Status `Menunggu Pembayaran` yang sudah lewat batas waktu tidak memblokir lagi. Ini mencegah pesanan yang ditinggalkan customer menahan mobil selamanya.

#### Bagaimana card katalog diputuskan?

Di `resources/views/customer/katalog.blade.php`, setiap mobil dihitung:

```php
$terboking = $adaFilterTanggal && in_array($mobil->car_id, $carIdsTerboking, true);
$dalamPerbaikan = $mobil->status === CarStatus::Perbaikan->value;
$jadwalNonaktif = $adaFilterTanggal
    && $mobil->nonaktif_at !== null
    && $mobil->nonaktif_at->lessThanOrEqualTo(Carbon::parse($tanggalSelesai)->endOfDay());

$dapatDipesan = ! $dalamPerbaikan && ! ($adaFilterTanggal && ($terboking || $jadwalNonaktif));
```

Lalu badge ditentukan:

- `Disewa` bila `$terboking`
- `Perbaikan` bila mobil sedang perbaikan
- `Nonaktif` bila jadwal nonaktif masuk rentang
- `Tersedia` bila aman

**Penting:** card mobil tidak dihapus dari hasil query hanya karena terbooking. Mobil yang terbooking **tetap tampil** dengan badge `Disewa`; link detail dan tombol pilihnya dinonaktifkan. Ini disengaja agar customer tahu mobil itu ada tetapi tidak tersedia untuk tanggal tersebut.

Kalau tidak ada filter tanggal, badge memakai `car.status` saat ini. Jadi mobil yang sudah dibooking untuk minggu depan tetap berbadge `Tersedia` hari ini.

Urutan singkatnya:

```mermaid
sequenceDiagram
    participant C as Customer
    participant K as KatalogController
    participant Car as Model Car
    participant R as Model Rental
    participant V as Blade katalog

    C->>K: GET /customer/katalog?tanggal_mulai=...&tanggal_selesai=...
    K->>K: rentangTanggal() validasi tanggal
    K->>Car: tampilDiKatalog() + filter harga/merk/jenis
    Car-->>K: daftar mobil
    K->>R: beririsan() + pemblokir() untuk car_id
    R-->>K: carIdsTerboking
    K->>V: cars + carIdsTerboking
    V-->>C: card + badge Disewa/Perbaikan/Nonaktif/Tersedia
```

Catatan: `rentangTanggal()` mengabaikan filter tanggal yang tidak valid (format salah, tanggal mulai di masa lalu, atau selesai sebelum mulai). Filter dianggap tidak ada, bukan menampilkan error.

---

### 4.2 C-06 Detail mobil

**Route:** `GET /customer/detail-mobil/{mobil}`
**Controller:** `PemesananController@detailCar`

Controller memakai route model binding: `{mobil}` otomatis diubah menjadi objek `Car` berdasarkan primary key `car_id`.

```php
$mobil = Car::tampilDiKatalog()->findOrFail($mobil->car_id);
```

Artinya mobil `Nonaktif` atau yang sudah di-soft-delete menghasilkan 404. Tanggal dari query string (`tanggal-mulai`, `tanggal-selesai`) diteruskan ke view.

Ketersediaan dihitung ulang di server lewat `mobilDapatDipesan()`:

1. Mobil `Perbaikan` langsung tidak bisa dipesan.
2. Kalau tanggal kosong, `$dapatDipesan` tetap bernilai true, tetapi tombol `Pilih Car` tetap nonaktif karena view mensyaratkan tanggal sudah terpilih (`$bisaLanjut`).
3. Tanggal diparse menjadi awal hari dan akhir hari.
4. Kalau tanggal selesai sebelum mulai, dianggap tidak ada masalah di tahap ini; validasi sebenarnya ada di langkah berikutnya.
5. Selain itu, panggil `$mobil->tersediaUntukRentang($start, $end)`.

View `customer/detail-mobil.blade.php` memakai `$dapatDipesan` untuk:

- menonaktifkan tombol `Pilih Car` bila mobil tidak tersedia,
- menonaktifkan tombol `Pilih Car` bila tanggal belum dipilih,
- menampilkan badge yang sesuai,
- mengirim tanggal terpilih sebagai hidden input ke halaman `ketersediaan-mobil`.

---

### 4.3 C-07 Pilih tanggal (di katalog)

Saat ini **tidak ada halaman `pilih-tanggal` terpisah**. Customer memilih rentang tanggal langsung di form filter katalog, lalu tanggal tersebut dibawa sebagai query string `tanggal-mulai` dan `tanggal-selesai` ke halaman detail mobil.

Alurnya:

1. Customer mengisi `tanggal_mulai` dan `tanggal_selesai` di katalog.
2. `KatalogController@index` memvalidasi rentang lewat `rentangTanggal()`; filter yang tidak valid dianggap tidak ada.
3. Saat card mobil dibuka, tanggal diteruskan ke `GET /customer/detail-mobil/{mobil}?tanggal-mulai=...&tanggal-selesai=...`.
4. Halaman detail hanya mengaktifkan tombol `Pilih Car` bila tanggal sudah terpilih dan mobil tersedia untuk rentang itu.
5. Saat tombol ditekan, form GET mengirim `id`, `tanggal-mulai`, dan `tanggal-selesai` ke `GET /customer/ketersediaan-mobil`.

Durasi baru dihitung di `ketersediaanCar()` secara inklusif:

```php
$start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
```

Contoh: 20 Desember sampai 22 Desember = **3 hari**, bukan 2 hari.

Halaman katalog dan detail belum menyimpan rental ke database. Penyimpanan baru terjadi saat customer menekan **Konfirmasi Pemesanan** di halaman ringkasan.

---

### 4.4 C-08 Cek ketersediaan

**Route:** `GET /customer/ketersediaan-mobil`
**Controller:** `PemesananController@ketersediaanCar`

Validasi input:

```php
'id' => ['required', 'integer', 'exists:car,car_id'],
'tanggal-mulai' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
'tanggal-selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal-mulai'],
```

Setelah validasi:

1. Ambil mobil yang masih tampil di katalog.
2. Parse tanggal menjadi `startOfDay()` dan `endOfDay()`.
3. Hitung durasi.
4. Panggil `mobilTersedia()`:

```php
Car::query()
    ->whereKey($mobil->car_id)
    ->tersediaUntuk($start, $end)
    ->exists();
```

5. Kalau tidak tersedia:
   - redirect kembali ke `detail-mobil` untuk mobil yang sama,
   - bawa tanggal yang dipilih,
   - simpan flash session `modal_tidak_tersedia`.
6. Kalau tersedia:
   - simpan draft: `car_id`, `start_date`, `end_date`, `duration`, `price_per_day`, `subtotal`,
   - tampilkan view `customer/ketersediaan-mobil`.

Modal S-01 ada di view `detail-mobil.blade.php` dan membaca flash session `modal_tidak_tersedia`; tombolnya mengarahkan customer kembali ke katalog untuk ganti tanggal atau ganti mobil.

Sampai tahap ini, **belum ada baris di tabel `rental`**. Semua masih di session.

---

### 4.5 C-09 sampai C-12: syarat, layanan, dan data diri

Semua langkah ini masih mengisi session draft yang sama.

#### C-09 Syarat & Ketentuan

- `GET /customer/syarat-dan-ketentuan` → `syarat()`
- `POST /customer/syarat-dan-ketentuan` → `syaratStore()`

Validasi:

```php
'setuju_syarat' => ['required', 'accepted']
```

Kalau valid, draft diisi `terms_accepted_at`.

#### C-10 Pilih layanan

- `GET /customer/pilihan-layanan`
- `POST /customer/pilihan-layanan` → `pilihanLayananStore()`

Pilihan:

- `dengan-sopir` → `self_driver = false`
- `lepas-kunci` → `self_driver = true`

Setelah itu customer diarahkan ke form detail layanan yang sesuai.

#### C-11 Detail layanan

- Dengan sopir: `detailLayananSopir()`
- Lepas kunci: `detailLayananLepasKunci()`
- Simpan: `detailLayananStore()` dengan `DetailLayananRequest`

Aturan:

- Dengan sopir: `pickup_point` wajib berisi alamat penjemputan; `handover_method` null.
- Lepas kunci + `diantar`: `pickup_point` wajib berisi alamat pengantaran.
- Lepas kunci + `ambil`: tanpa alamat; `handover_method = Ambil di garasi`.

Biaya sopir dihitung di server:

```php
$driverFee = $selfDriver ? 0 : (int) config('rental.driver_fee_per_day') * (int) $this->draft('duration');
$subtotal = (int) $this->draft('subtotal');
$totalRental = $subtotal + $driverFee;
```

Nilai `config('rental.driver_fee_per_day')` default-nya Rp75.000 per hari (bisa diubah lewat `.env`).

#### C-12 Data diri dan dokumen

- `GET /customer/data-diri`
- `POST /customer/data-diri` → `dataDiriStore()` dengan `DataDiriRequest`

Validasi:

- nama lengkap wajib, maksimal 100 karakter,
- nomor HP wajib, maksimal 15 karakter,
- NIK wajib 16 digit angka,
- foto KTP, SIM, dan swafoto wajib berupa gambar `jpg/jpeg/png/webp`, maksimal 2048 KB.

Penyimpanan:

- NIK dienkripsi di session dengan `Crypt::encryptString()`.
- Foto disimpan di disk **local/private** pada folder `verifikasi/ktp`, `verifikasi/sim`, `verifikasi/selfie`.
- NIK nantinya disimpan di `rental.customer_nik` yang memakai cast `encrypted`.
- Foto hanya bisa diakses lewat route terproteksi, bukan URL publik.

Kalau customer mengganti data, file draft lama dihapus dulu agar tidak menumpuk.

Karena C-07 sampai C-12 hanya menulis ke session, draft akan hilang bila session berakhir sebelum customer menekan **Konfirmasi Pemesanan**.

---

### 4.6 C-13 Ringkasan dan pembuatan rental (atomik)

**Route:** `GET/POST /customer/ringkasan-pemesanan`
**Controller:** `ringkasan()` dan `ringkasanStore()`

`ringkasanStore()` adalah titik pertama yang menulis transaksi ke database. Sebelumnya, `draftLengkap()` memastikan draft sudah berisi:

- `car_id`
- nama customer
- path foto KTP
- path foto SIM
- path foto selfie
- `total_rental`
- `terms_accepted_at`

Kalau belum lengkap, customer dikembalikan ke katalog.

#### Transaksi database

```php
$rental = DB::transaction(function () use ($draft, $request): Rental {
    $mobil = Car::whereKey($draft['car_id'])->lockForUpdate()->firstOrFail();

    if (! $this->mobilTersedia($mobil, $start, $end)) {
        abort(409, 'Car tidak tersedia pada tanggal yang dipilih.');
    }

    $rental = Rental::create([...]);

    AddOn::create([...]);

    $rental->bookingHistories()->create([
        'sequence_no' => 1,
        'status' => RentalStatus::MenungguPembayaran,
        'changed_by' => $request->user()->account_id,
        'note' => 'Pemesanan dibuat',
    ]);

    return $rental;
});
```

Kenapa harus transaksi dan `lockForUpdate()`?

- `DB::transaction` membuat semua operasi berhasil bersama atau gagal bersama.
- `lockForUpdate()` mengunci baris mobil selama transaksi. Kalau dua customer menekan konfirmasi hampir bersamaan, satu akan menunggu, lalu mengecek ulang ketersediaan. Ini mencegah dua rental berbeda memesan mobil yang sama pada tanggal yang sama.
- Ketersediaan **dicek ulang di dalam transaksi**, bukan hanya mengandalkan pengecekan di halaman katalog.

Data yang dibuat:

| Tabel | Isi |
|---|---|
| `rental` | `trx_code`, `account_id`, `car_id`, tanggal, durasi, snapshot harga, data penyewa, `status = Menunggu Pembayaran`, `expires_at = now + 30 menit`. |
| `add_on` | `handover_method`, `pickup_point`, `driver_fee`. |
| `booking_history` | Urutan 1, status `Menunggu Pembayaran`, catatan `Pemesanan dibuat`. |

`trx_code` dibuat dengan format `TRX-` + nomor urut berbasis `rental_id` terbesar + 1, misalnya `TRX-000001`.

Nilai yang sengaja belum diisi:

- `booking_code` → null
- `invoice_number` → null
- `invoice_issued_at` → null

Ketiganya baru diisi saat admin mengonfirmasi pembayaran.

#### Contoh perhitungan

Mobil Rp500.000/hari, sewa 20–22 Desember 2026 (3 hari), dengan sopir:

```text
subtotal     = 500.000 × 3 = 1.500.000
driver_fee   = 75.000 × 3  =   225.000
total_rental = 1.500.000 + 225.000 = 1.725.000
```

Kalau lepas kunci, `driver_fee = 0` dan `total_rental = subtotal`.

#### Setelah transaksi berhasil

- Session draft `pemesanan_draft` dihapus.
- `pemesanan_terakhir` diisi `rental_id`.
- Customer diarahkan ke `GET /customer/pilihan-pembayaran`.

```mermaid
sequenceDiagram
    participant C as Customer
    participant P as PemesananController
    participant DB as Database
    participant V as View

    C->>P: POST /customer/ringkasan-pemesanan
    P->>P: draftLengkap()?
    P->>DB: BEGIN
    P->>DB: SELECT car ... FOR UPDATE
    P->>DB: cek ulang ketersediaan
    P->>DB: INSERT rental
    P->>DB: INSERT add_on
    P->>DB: INSERT booking_history (seq 1)
    P->>DB: COMMIT
    P->>P: hapus session draft
    P-->>C: redirect ke pilihan pembayaran
```

---

### 4.7 C-14 Pilihan metode pembayaran

**Route:** `GET /customer/pilihan-pembayaran`
**Controller:** `pilihanPembayaran()`

Controller:

1. Mengambil rental berdasarkan `session('pemesanan_terakhir')` dan `account_id` customer yang login.
2. Memanggil `$this->paymentExpiry->batalkanJikaKedaluwarsa($rental)` dari service `PaymentExpiryService`.
3. Kalau rental ternyata sudah `Dibatalkan`, customer diarahkan ke dashboard dengan pesan gagal.
4. Menampilkan ringkasan dan pilihan QRIS/Tunai.

Halaman ini tidak membuat payment. Payment baru dibuat saat customer membuka halaman QRIS atau Tunai.

Batas waktu yang ditampilkan:

- QRIS: 10 menit (`rental.qris_ttl_minutes`).
- Tunai: 3 jam (`rental.cash_ttl_hours`), atau menit bila `rental.cash_ttl_minutes` diisi.

---

### 4.8 Membuat payment QRIS atau Tunai

**Route:**
- `GET /customer/pembayaran-qris`
- `GET /customer/pembayaran-tunai`

**Controller:** `pembayaranQris()`, `pembayaranTunai()`, keduanya memanggil `tampilkanPembayaran()`.

Alur `tampilkanPembayaran()`:

1. Ambil rental milik customer dari session/`id`.
2. Tentukan status rental yang boleh membuka halaman:
   - QRIS: `Menunggu Pembayaran` atau `Menunggu Verifikasi`
   - Tunai: hanya `Menunggu Pembayaran`
3. Kalau ada payment `Sewa` aktif dengan metode berbeda, redirect ke halaman metode yang benar.
4. Kalau payment sudah kedaluwarsa, batalkan rental lalu redirect dengan pesan gagal.
5. Kalau belum ada payment, panggil `buatPaymentSewa()`.
6. Tampilkan halaman QRIS/Tunai.

#### `buatPaymentSewa()`

Semua dalam satu transaksi:

```php
DB::transaction(function () use ($rental, $metode): Payment {
    $rentalTerkunci = Rental::whereKey($rental->rental_id)->lockForUpdate()->firstOrFail();

    $aktif = $rentalTerkunci->payments()
        ->where('type', PaymentType::Sewa)
        ->whereIn('status', [PaymentStatus::MenungguPembayaran, PaymentStatus::MenungguKonfirmasi])
        ->first();

    if ($aktif) {
        return $aktif; // jangan buat payment ganda
    }

    $expiresAt = $this->batasBayar($metode);
    $rentalTerkunci->update(['expires_at' => $expiresAt]);

    $payment = $rentalTerkunci->payments()->create([
        'type' => PaymentType::Sewa,
        'method' => $metode,
        'amount' => $rentalTerkunci->total_rental,
        'status' => PaymentStatus::MenungguPembayaran,
        'expires_at' => $expiresAt,
    ]);

    // QRIS: charge Midtrans lalu simpan qris
    // Tunai: buat cash dengan kode TNI-XXXX-XXXX
});
```

Aturan penting:

- Satu rental hanya boleh punya **satu payment `Sewa` aktif** (`Menunggu Pembayaran` atau `Menunggu Konfirmasi`).
- `amount` selalu `total_rental` dari server, bukan input customer.
- Saat payment dibuat, `rental.expires_at` disamakan dengan `payment.expires_at`. Tujuannya agar aturan pemblokir tanggal dan auto-cancel memakai batas waktu yang sama.
- `late_fee` tidak masuk ke `total_rental`.

#### QRIS

1. Buat `qr_ref` unik, misalnya `TRX-000001-1767225600-AB12CD`.
2. Panggil `chargeQris()` pada service `MidtransClient`.
3. Midtrans dipanggil dengan:
   - `payment_type = gopay`
   - `gross_amount = total_rental`
   - `custom_expiry` 10 menit
   - item details: sewa mobil + biaya sopir bila ada
4. Ambil URL QR dari `actions[name=generate-qr-code].url`.
5. Simpan baris `qris` dengan `qr_ref` dan `qr_code`.
6. Simpan respons terakhir Midtrans ke kolom `qris.raw_payload`.

Kalau charge gagal, transaksi dibatalkan agar tidak ada payment yatim, lalu customer diberi pesan untuk mencoba lagi.

#### Tunai

1. Buat payment `Sewa`/`Tunai`/`Menunggu Pembayaran`.
2. Buat baris `cash` dengan kode unik `TNI-XXXX-XXXX` (delapan karakter campuran huruf dan angka).
3. Tidak ada panggilan Midtrans.
4. Halaman menampilkan kode, total, batas 3 jam, dan instruksi pembayaran di garasi.

---

### 4.9 QRIS: webhook, status, dan polling

#### Halaman QRIS

Halaman `customer/pembayaran-qris.blade.php`:

- Menampilkan QR, nominal, hitung mundur, dan status.
- Melakukan polling ke `GET /customer/pembayaran/status` setiap 3 detik.
- Saat server mengembalikan `paid = true`, halaman menampilkan "Pembayaran diterima" lalu redirect ke dashboard customer.
- Saat server mengembalikan `expired = true`, halaman menampilkan "Pembayaran gagal" lalu redirect ke dashboard.

Polling tidak memanggil Midtrans dari browser. Browser hanya bertanya ke server; server dapat membatalkan rental bila payment sudah melewati batas waktu, tetapi polling tidak pernah menandai pembayaran berhasil.

#### Endpoint status

**Route:** `GET /customer/pembayaran/status`
**Controller:** `statusPembayaran()`

Controller:

1. Mengambil rental milik customer (`$request->user()->rentals()->find($rentalId)`), sehingga customer tidak bisa melihat rental orang lain.
2. Mengambil payment `Sewa` terbaru.
3. Kalau payment sudah lewat `expires_at`, panggil `PaymentExpiryService` untuk membatalkan.
4. Mengembalikan JSON:

```json
{
  "status": "Menunggu Konfirmasi",
  "paid": true,
  "expired": false,
  "expires_at": "2026-12-11T10:10:00+07:00",
  "redirect_url": "https://domain/customer/beranda"
}
```

`paid` bernilai `true` untuk status `Menunggu Konfirmasi` **dan** `Berhasil`. Artinya halaman customer sudah menganggap pembayaran diterima, walaupun secara bisnis masih menunggu admin.

#### Webhook Midtrans

**Route:** `POST /webhooks/qris`
**Controller:** `QrisWebhookController`

Route ini dikecualikan dari CSRF di `bootstrap/app.php`:

```php
$middleware->preventRequestForgery(except: ['webhooks/qris']);
```

Alur webhook:

```mermaid
sequenceDiagram
    participant M as Midtrans
    participant W as QrisWebhookController
    participant Q as Model Qris
    participant MC as MidtransClient
    participant U as PaymentStatusUpdater
    participant DB as Database

    M->>W: POST /webhooks/qris (order_id, signature_key, ...)
    W->>W: validasi payload
    W->>W: hitung SHA512(order_id + status_code + gross_amount + signature_secret_key)
    W->>W: bandingkan dengan hash_equals()
    W->>Q: cari qris.qr_ref = order_id
    W->>MC: GET /v2/{order_id}/status
    MC-->>W: transaction_status terbaru
    W->>U: applyMidtrans(order_id, statusPayload)
    U->>DB: lock rental lalu payment
    U->>DB: update status payment/rental + raw_payload
    W-->>M: 200 OK
```

Aturan keamanan:

- Signature memakai **Signature Secret Key**, bukan Server Key.
- Harus memanggil **Get Status** Midtrans; `transaction_status` dari notifikasi tidak dipercaya sebagai sumber akhir.
- Get Status harus berstatus code `200`, `201`, atau `407` dan punya `transaction_status`; kalau tidak, balas `502` dan jangan ubah status.
- `qris.qr_ref` menjadi kunci idempotensi. Webhook duplikat tidak boleh menulis `booking_history` ganda.

Pemetaan status dari `PaymentStatusUpdater`:

| `transaction_status` | Payment | Rental |
|---|---|---|
| `settlement` | `Menunggu Konfirmasi` | `Menunggu Verifikasi` |
| `pending` | tidak berubah | tidak berubah |
| `deny`, `failure` | `Gagal` | tidak berubah |
| `expire`, `cancel` | `Kadaluarsa` | `Dibatalkan` (bila rental masih `Menunggu Pembayaran` / `Menunggu Verifikasi`) |
| `refund`, lainnya | tidak berubah | tidak berubah |

Kalau payment QRIS `Gagal` sementara rental belum dibatalkan, customer dapat membuka halaman QRIS lagi. Server akan membuat payment baru dengan `qr_ref` baru selama tidak ada payment `Sewa` aktif.

Saat `settlement`:

```php
$payment->update(['status' => PaymentStatus::MenungguKonfirmasi]);

if ($rental->status === RentalStatus::MenungguPembayaran) {
    $rental->transitionTo(
        RentalStatus::MenungguVerifikasi,
        null,
        'Webhook QRIS diterima'
    );
}
```

Perhatikan:

- `paid_at` **tidak** diisi di webhook.
- `booking_code` dan `invoice_number` **tidak** dibuat di webhook.
- Yang terjadi hanya payment masuk ke `Menunggu Konfirmasi` dan rental ke `Menunggu Verifikasi`.

---

### 4.10 Tunai: menunggu admin di garasi

Tunai tidak memakai webhook. Alurnya:

1. Customer memilih Tunai.
2. Server membuat payment `Tunai` + baris `cash` dengan kode `TNI-XXXX-XXXX`.
3. Customer melihat kode dan batas 3 jam.
4. Customer datang ke garasi dan menunjukkan kode.
5. Admin mencari transaksi berdasarkan kode tunai di halaman transaksi.
6. Admin memeriksa data dan dokumen.
7. Admin menekan **Konfirmasi Pembayaran**.
8. Payment langsung `Berhasil`, rental `Pembayaran Berhasil`.

Tidak ada status `Menunggu Konfirmasi` atau `Menunggu Verifikasi` untuk Tunai. Kode tunai hanya alat bantu pencarian admin, bukan validasi pembayaran.

---

### 4.11 Menunggu konfirmasi admin: apa yang sebenarnya tersimpan?

Inilah bagian yang sering disalahpahami. "Menunggu konfirmasi admin" bukan satu status rental tersendiri. Yang tersimpan adalah kombinasi status rental dan payment:

| Metode | Status rental | Status payment | Arti |
|---|---|---|---|
| QRIS | `Menunggu Verifikasi` | `Menunggu Konfirmasi` | Uang sudah masuk gateway, admin perlu memeriksa dan mengonfirmasi. |
| Tunai | `Menunggu Pembayaran` | `Menunggu Pembayaran` | Customer belum/tengah membayar di garasi; admin belum mengonfirmasi. |

#### Query daftar menunggu konfirmasi

Method `rentalMenungguKonfirmasi()` di `AdminController` mencari:

- rental `Menunggu Verifikasi` yang punya payment `Sewa` berstatus `Menunggu Konfirmasi`, **atau**
- rental `Menunggu Pembayaran` yang punya payment `Sewa` metode `Tunai`, status `Menunggu Pembayaran`, dan belum kedaluwarsa.

Query ini dipakai di:

- dashboard admin (`A-02`) untuk jumlah dan daftar "Pembayaran Menunggu Konfirmasi",
- halaman transaksi admin,
- statistik "menunggu konfirmasi".

#### Halaman detail transaksi admin

**Route:** `GET /admin/transaksi/{rental}`
**Controller:** `AdminController@showTransaksi`

Controller memuat:

- mobil,
- add-on,
- payment beserta qris/cash,
- booking history.

Lalu menentukan tombol yang boleh tampil:

- `bisaDikonfirmasi` — dari `bisaKonfirmasiPembayaran()`
- `bisaSerahTerima`
- `bisaDiselesaikan`
- `bisaDibatalkan`

Admin juga bisa membuka dokumen KTP, SIM, dan selfie lewat route:

```text
GET /admin/transaksi/{rental}/dokumen/{jenis}
```

File dibaca dari disk private dan hanya bisa diakses admin.

#### Aturan tombol Konfirmasi Pembayaran

`bisaKonfirmasiPembayaran()`:

```php
if ($status === RentalStatus::MenungguVerifikasi) {
    return $payment->status === PaymentStatus::MenungguKonfirmasi; // QRIS
}

return $status === RentalStatus::MenungguPembayaran
    && $payment->method === PaymentMethod::Tunai
    && $payment->status === PaymentStatus::MenungguPembayaran
    && ($payment->expires_at === null || $payment->expires_at->greaterThan(now())); // Tunai
```

Artinya:

- QRIS yang belum dibayar tidak bisa dikonfirmasi.
- Tunai yang sudah kedaluwarsa tidak bisa dikonfirmasi.
- QRIS yang sudah `Menunggu Konfirmasi` bisa dikonfirmasi.
- Tunai yang masih `Menunggu Pembayaran` dan belum lewat batas bisa langsung dikonfirmasi.

#### Proses konfirmasi pembayaran

**Route:** `POST /admin/transaksi/{rental}/konfirmasi-pembayaran`
**Controller:** `AdminController@konfirmasiPembayaran`

Semua dalam satu `DB::transaction`:

1. Kunci baris rental dengan `lockForUpdate()`.
2. Ambil payment `Sewa` yang statusnya `Menunggu Pembayaran` atau `Menunggu Konfirmasi`, lalu kunci juga.
3. Panggil `bisaKonfirmasiPembayaran()`. Kalau tidak valid → `abort(409)`.
4. Update payment:

```php
$payment->update([
    'status' => PaymentStatus::Berhasil,
    'paid_at' => now(),
    'confirmed_by' => $admin->account_id,
    'confirmed_at' => now(),
]);
```

5. Isi kode booking dan invoice di rental:

```php
$rental->update([
    'booking_code' => $this->kodeBooking(),      // BK-XXXXXX
    'invoice_number' => $this->nomorInvoice(),   // INV-2026-0001
    'invoice_issued_at' => now(),
]);
```

6. Ubah status rental lewat satu-satunya jalur resmi:

```php
$rental->transitionTo(
    RentalStatus::PembayaranBerhasil,
    $admin,
    'Pembayaran dikonfirmasi admin'
);
```

7. `transitionTo()` menulis baris `booking_history` baru dengan `sequence_no = max + 1`.

```mermaid
sequenceDiagram
    participant A as Admin
    participant AC as AdminController
    participant DB as Database
    participant R as Rental

    A->>AC: POST /admin/transaksi/{id}/konfirmasi-pembayaran
    AC->>DB: BEGIN
    AC->>DB: SELECT rental FOR UPDATE
    AC->>DB: SELECT payment Sewa FOR UPDATE
    AC->>AC: cek bisaKonfirmasiPembayaran()
    AC->>DB: payment -> Berhasil + paid_at + confirmed_by
    AC->>DB: rental -> booking_code + invoice_number
    AC->>R: transitionTo(Pembayaran Berhasil)
    R->>DB: INSERT booking_history
    AC->>DB: COMMIT
    AC-->>A: redirect back + pesan sukses
```

Hasil akhir konfirmasi:

- `payment.status = Berhasil`
- `payment.paid_at` terisi
- `payment.confirmed_by` dan `confirmed_at` terisi
- `rental.status = Pembayaran Berhasil`
- `rental.booking_code` terbit
- `rental.invoice_number` dan `invoice_issued_at` terbit
- `booking_history` bertambah satu baris
- Customer bisa melihat kode booking dan invoice di halaman detail pesanan, lalu membuka invoice lewat `GET /customer/invoice?id={rental_id}` setelah `invoice_number` terbit

Klik ganda aman: request kedua tidak lagi menemukan payment `Sewa` yang aktif, sehingga ditolak `409` dan kode booking/invoice tidak terbit dua kali.

---

### 4.12 Setelah konfirmasi: scheduler dan serah terima

Setelah admin mengonfirmasi, rental berstatus `Pembayaran Berhasil`, tetapi mobil belum otomatis `Disewa` dan rental belum otomatis `Berjalan`. Itu tugas scheduler.

#### `rentals:tick` — tiap menit

`app/Console/Commands/RentalsTickCommand.php`:

- `Pembayaran Berhasil` + `start_date <= now()` → `Berjalan`.
- Saat menjadi `Berjalan`, `transitionTo()` juga mengubah `car.status` menjadi `Disewa`.
- `Berjalan` + `end_date < now()` → `Terlambat`.

#### `rentals:expire` — tiap menit

`app/Console/Commands/ExpireRentalsCommand.php` memanggil `PaymentExpiryService` untuk rental:

- status `Menunggu Pembayaran` atau `Menunggu Verifikasi`,
- punya payment `Sewa` yang masih `Menunggu Pembayaran`,
- `payment.expires_at <= now()`.

Aksi:

- payment → `Kadaluarsa`,
- `rental.cancelled_at` diisi,
- rental → `Dibatalkan` lewat `transitionTo()`,
- `booking_history` bertambah.

Payment yang sudah `Menunggu Konfirmasi` atau `Berhasil` tidak dibatalkan otomatis.

#### `mobils:deactivate-scheduled` dan `mobils:purge-inactive`

Bukan bagian inti alur pembayaran, tetapi terkait katalog:

- `mobils:deactivate-scheduled` mengubah mobil menjadi `Nonaktif` saat `nonaktif_at` tiba. Kalau masih ada rental pemblokir, jadwalnya dimundurkan.
- `mobils:purge-inactive` melakukan soft delete mobil `Nonaktif` yang tidak punya rental pemblokir.

#### Serah terima unit

Admin bisa mencatat **Serah Terima Unit** di halaman detail transaksi. Aksi ini:

- hanya menambah satu baris `booking_history` dengan catatan `Unit diserahkan ke customer`,
- **tidak** mengubah `rental.status`,
- **tidak** mengubah `car.status`.

Perubahan `Pembayaran Berhasil → Berjalan` tetap dilakukan scheduler saat `start_date` tiba.

#### Penyelesaian

Saat mobil dikembalikan, admin menekan **Selesaikan Transaksi**:

- `returned_at` diisi,
- jika tepat waktu: rental `Selesai`, mobil `Tersedia` bila statusnya `Disewa`, `late_fee = 0`,
- jika terlambat: denda dihitung server dari `rental.late_fee_per_hour`; payment `Denda` dibuat bila admin memilih konfirmasi denda dan `late_fee > 0`; bila `late_fee = 0`, rental tetap selesai tanpa payment denda,
- `transitionTo(Selesai)` menulis history.

---

## 5. Peta status

### 5.1 Status rental

```mermaid
stateDiagram-v2
    [*] --> MenungguPembayaran: Customer konfirmasi pesanan
    MenungguPembayaran --> MenungguVerifikasi: Webhook QRIS settlement
    MenungguPembayaran --> PembayaranBerhasil: Admin konfirmasi Tunai
    MenungguVerifikasi --> PembayaranBerhasil: Admin konfirmasi QRIS
    PembayaranBerhasil --> Berjalan: Scheduler start_date
    Berjalan --> Terlambat: Scheduler lewat end_date
    Berjalan --> Selesai: Admin selesaikan
    Terlambat --> Selesai: Admin selesaikan
    MenungguPembayaran --> Dibatalkan: Expired / admin batalkan
    MenungguVerifikasi --> Dibatalkan: Expired / admin batalkan
    PembayaranBerhasil --> Dibatalkan: Admin batalkan
```

### 5.2 Status payment

```mermaid
stateDiagram-v2
    [*] --> MenungguPembayaran: Payment dibuat
    MenungguPembayaran --> MenungguKonfirmasi: QRIS settlement
    MenungguPembayaran --> Berhasil: Admin konfirmasi Tunai
    MenungguKonfirmasi --> Berhasil: Admin konfirmasi QRIS
    MenungguPembayaran --> Gagal: QRIS deny/failure
    MenungguPembayaran --> Kadaluarsa: Expired
    MenungguKonfirmasi --> Kadaluarsa: Admin batalkan
```

### 5.3 Siapa yang boleh mengubah status?

| Perubahan | Pelaku | Kode |
|---|---|---|
| Rental dibuat `Menunggu Pembayaran` | Customer | `PemesananController@ringkasanStore()` |
| `Menunggu Pembayaran → Menunggu Verifikasi` | Webhook QRIS | `PaymentStatusUpdater` |
| `Menunggu Pembayaran → Pembayaran Berhasil` | Admin (Tunai) | `AdminController@konfirmasiPembayaran()` |
| `Menunggu Verifikasi → Pembayaran Berhasil` | Admin (QRIS) | `AdminController@konfirmasiPembayaran()` |
| `Pembayaran Berhasil → Berjalan` | Scheduler | `rentals:tick` |
| `Berjalan → Terlambat` | Scheduler | `rentals:tick` |
| `Berjalan/Terlambat → Selesai` | Admin | `AdminController@selesaikan()` |
| `Menunggu Pembayaran/Verifikasi → Dibatalkan` | Scheduler/admin | `PaymentExpiryService` / `AdminController@batalkan()` |

Semua perubahan `rental.status` wajib lewat `$rental->transitionTo()`. Method ini:

- memvalidasi transisi yang diizinkan,
- mengunci baris rental,
- menghitung `sequence_no` berikutnya,
- menulis `booking_history`,
- mengubah `car.status` bila transisi ke `Berjalan` atau `Selesai`.

---

## 6. Daftar endpoint penting

| Metode | URL | Controller | Fungsi |
|---|---|---|---|
| GET | `/customer/katalog` | `KatalogController@index` | Katalog + filter tanggal/harga/merek. |
| GET | `/customer/detail-mobil/{mobil}` | `PemesananController@detailCar` | Detail mobil + cek ketersediaan. |
| GET | `/customer/ketersediaan-mobil` | `PemesananController@ketersediaanCar` | Cek ketersediaan dan simpan draft. |
| GET/POST | `/customer/syarat-dan-ketentuan` | `syarat()`, `syaratStore()` | Persetujuan syarat. |
| POST | `/customer/pilihan-layanan` | `pilihanLayananStore()` | Dengan sopir / lepas kunci. |
| POST | `/customer/detail-layanan` | `detailLayananStore()` | Alamat, metode penerimaan, biaya sopir. |
| POST | `/customer/data-diri` | `dataDiriStore()` | Data diri + dokumen private. |
| GET/POST | `/customer/ringkasan-pemesanan` | `ringkasan()`, `ringkasanStore()` | Ringkasan + buat rental atomik. |
| GET | `/customer/pilihan-pembayaran` | `pilihanPembayaran()` | Pilih QRIS/Tunai. |
| GET | `/customer/pembayaran-qris` | `pembayaranQris()` | Buat/tampilkan QRIS. |
| GET | `/customer/pembayaran-tunai` | `pembayaranTunai()` | Buat/tampilkan kode tunai. |
| GET | `/customer/pembayaran/status` | `statusPembayaran()` | Polling status untuk halaman customer. |
| POST | `/webhooks/qris` | `QrisWebhookController` | Webhook Midtrans tervalidasi. |
| GET | `/admin/dashboard` | `AdminController@index` | Ringkasan + daftar menunggu konfirmasi. |
| GET | `/admin/transaksi` | `AdminController@transaksi` | Daftar transaksi belum selesai. |
| GET | `/admin/transaksi/{rental}` | `AdminController@showTransaksi` | Detail + tombol aksi admin. |
| GET | `/admin/transaksi/{rental}/dokumen/{jenis}` | `AdminController@dokumen` | Stream KTP/SIM/selfie. |
| POST | `/admin/transaksi/{rental}/konfirmasi-pembayaran` | `AdminController@konfirmasiPembayaran` | Konfirmasi pembayaran. |
| POST | `/admin/transaksi/{rental}/serah-terima` | `AdminController@serahTerima` | Catat serah terima. |
| POST | `/admin/transaksi/{rental}/selesaikan` | `AdminController@selesaikan` | Selesaikan transaksi. |
| POST | `/admin/transaksi/{rental}/batalkan` | `AdminController@batalkan` | Batalkan pesanan. |

Semua route customer di atas berada di middleware `auth` + `customer`; route admin di middleware `auth` + `admin`.

---

## 7. Di mana aturan bisnis “tinggal”?

Kalau ingin mengubah perilaku, cari aturannya di tempat ini agar tidak menduplikasi logika:

| Aturan | Lokasi |
|---|---|
| Mobil apa yang tampil di katalog | `Car::tampilDiKatalog()` |
| Mobil tersedia untuk tanggal tertentu | `Car::tersediaUntuk()` |
| Tanggal rental beririsan | `Rental::beririsan()` |
| Status rental yang memblokir | `Rental::pemblokir()` |
| Perubahan status rental yang sah | `$rental->transitionTo()` |
| Mobil `Disewa`/`Tersedia` saat rental mulai/selesai | `$rental->transitionTo()` |
| Pembatalan otomatis | `PaymentExpiryService` |
| Perubahan status dari webhook QRIS | `PaymentStatusUpdater` |
| Konfirmasi pembayaran + kode booking/invoice | `AdminController@konfirmasiPembayaran()` |
| Biaya sopir dan TTL | `config/rental.php` |
| Denda keterlambatan | `LateFeeCalculator` (tarif snapshot `rental.late_fee_per_hour`) |
| Midtrans charge/status | `MidtransClient` |
| Jadwal scheduler | `bootstrap/app.php` |

Prinsipnya:

- **Satu aturan, satu tempat.** Kalau aturan ketersediaan berubah, ubah scope di model, bukan menyalin query ke banyak controller.
- **Status rental hanya lewat `transitionTo()`.** Jangan `update(['status' => ...])` langsung.
- **Harga selalu dari server.** Controller menghitung ulang total dari draft/DB, bukan menerima nominal dari form.

---

## 8. Konsep Laravel yang muncul di alur ini

### Route dan middleware

```php
Route::middleware(['auth', 'customer'])->group(function () {
    Route::get('/katalog', [KatalogController::class, 'index'])->name('katalog');
});
```

- `Route::get()` menghubungkan URL ke method controller.
- `middleware(['auth', 'customer'])` memastikan hanya customer login yang bisa masuk.
- `->name('customer.katalog')` membuat nama route yang dipakai `route('customer.katalog')` di Blade.

### Controller dan dependency injection

```php
public function __construct(
    private MidtransClient $midtrans,
    private PaymentExpiryService $paymentExpiry,
) {}
```

Laravel otomatis membuat instance service dan menyuntikkannya ke controller. Controller tidak perlu `new MidtransClient()`.

### Eloquent model dan relasi

```php
$rental->payments()->create([...]);
$rental->mobil; // relasi belongsTo
$rental->addOn; // relasi hasOne
```

- `hasMany`, `belongsTo`, `hasOne` menghubungkan tabel.
- Nama relasi biasanya mengikuti method di model, bukan nama tabel.

### Query scope

```php
Car::query()->tampilDiKatalog()->get();
```

Scope adalah method khusus di model yang menambahkan kondisi query. Contoh: `tampilDiKatalog()`, `tersediaUntuk()`, `beririsan()`, `pemblokir()`.

### Enum cast

```php
'status' => RentalStatus::class,
```

Dengan cast ini, `$rental->status` bukan string mentah, tetapi objek enum. Perbandingan memakai `RentalStatus::MenungguPembayaran`.

### Session

```php
session(['pemesanan_draft' => [...]]);
```

Session dipakai untuk menyimpan draft pemesanan sebelum customer menekan konfirmasi. Data ini belum masuk database. File dokumen sudah tersimpan di disk private, tetapi baru ditautkan ke rental saat `ringkasanStore()`.

### Transaksi dan lock

```php
DB::transaction(function () {
    $mobil = Car::whereKey($id)->lockForUpdate()->firstOrFail();
    // ...
});
```

- `DB::transaction` = semua berhasil atau semua dibatalkan.
- `lockForUpdate` = kunci baris sampai transaksi selesai, sehingga request lain menunggu.

### Validasi dengan Form Request

`DataDiriRequest` dan `DetailLayananRequest` memisahkan aturan validasi dari controller. Controller tinggal memanggil `$request->validated()`.

### Blade

```blade
@if ($dapatDipesan)
    <a href="{{ route('customer.detail-mobil', $mobil->car_id) }}">Pilih Car</a>
@endif
```

Blade adalah template HTML. Logika badge dan tombol ada di sini, tetapi keputusan ketersediaan tetap dihitung di server/controller.

### JSON dan polling

```php
return response()->json([
    'status' => $payment->status->value,
    'paid' => ...,
]);
```

JavaScript di halaman pembayaran memanggil endpoint ini berkala. Server tetap sumber kebenaran status.

### Scheduler

`bootstrap/app.php` mendaftarkan command tiap menit:

```php
$schedule->command('rentals:expire')->everyMinute()->withoutOverlapping(5);
$schedule->command('rentals:tick')->everyMinute()->withoutOverlapping(5);
```

Di lokal, jalankan `php artisan schedule:work` agar scheduler hidup. Di production, gunakan cron `* * * * * php artisan schedule:run`.

---

## 9. Urutan membaca kode yang disarankan

Kalau baru pertama kali membuka proyek ini, baca dengan urutan ini:

1. `routes/web.php` — lihat URL dan controller yang dipanggil.
2. `app/Http/Controllers/KatalogController.php` — pahami filter tanggal.
3. `app/Models/Car.php` — pahami `tampilDiKatalog()` dan `tersediaUntuk()`.
4. `app/Models/Rental.php` — pahami `beririsan()`, `pemblokir()`, dan `transitionTo()`.
5. `resources/views/customer/katalog.blade.php` — lihat bagaimana badge dihitung.
6. `app/Http/Controllers/PemesananController.php` — baca method berurutan:
   - `detailCar()`
   - `ketersediaanCar()`
   - `syaratStore()`
   - `pilihanLayananStore()`
   - `detailLayananStore()`
   - `dataDiriStore()`
   - `ringkasanStore()`
   - `pilihanPembayaran()`
   - `tampilkanPembayaran()`
   - `buatPaymentSewa()`
   - `statusPembayaran()`
7. `app/Services/Payment/PaymentStatusUpdater.php` — pahami webhook QRIS.
8. `app/Http/Controllers/AdminController.php` — pahami konfirmasi admin.
9. `bootstrap/app.php` dan command scheduler — pahami perubahan status otomatis.
10. Test di `tests/Feature` — lihat contoh alur yang sudah diuji.

### Test yang bisa dijadikan contoh

| File test | Yang bisa dipelajari |
|---|---|
| `tests/Feature/PemesananMobilTest.php` | Alur F004 lengkap dari detail mobil sampai draft dan pembuatan rental. |
| `tests/Feature/KatalogMobilTest.php` | Mobil terbooking tetap tampil dengan badge `Disewa`; mobil nonaktif disembunyikan. |
| `tests/Feature/KetersediaanMobilTest.php` | Cek ketersediaan, modal S-01, dan validasi tanggal. |
| `tests/Feature/PembayaranKedaluwarsaTest.php` | Pembayaran kedaluwarsa membatalkan rental; payment yang sudah menunggu konfirmasi tidak dibatalkan. |
| `tests/Feature/RentalExpiryTest.php` | Perilaku `rentals:expire` dan idempotensi history. |
| `tests/Feature/QrisWebhookTest.php` | Signature, Get Status, settlement, expire, dan idempotensi webhook. |
| `tests/Feature/QrisPaymentStatusTest.php` | Endpoint polling status dan kepemilikan rental. |
| `tests/Feature/TransaksiFilterDanRiwayatTest.php` | Konfirmasi pembayaran admin, kode booking, invoice, tunai, dan pembatalan. |
| `tests/Feature/SchedulerCommandTest.php` | `rentals:tick`, penonaktifan mobil terjadwal, dan purge. |

---

## 10. Kesalahpahaman yang sering terjadi

1. **“Mobil yang terbooking dihapus dari katalog.”**
   Tidak. Mobil tetap tampil dengan badge `Disewa` dan tombol pilih dinonaktifkan. Yang disembunyikan hanya mobil `Nonaktif` dan mobil yang sudah di-soft-delete.

2. **“QRIS settlement berarti pembayaran sudah final.”**
   Belum. Payment menjadi `Menunggu Konfirmasi`, rental `Menunggu Verifikasi`, dan admin masih harus menekan Konfirmasi Pembayaran.

3. **“Setelah payment Berhasil, rental otomatis Berjalan.”**
   Tidak. Payment `Berhasil` dan rental `Pembayaran Berhasil` terjadi saat admin konfirmasi. Rental baru menjadi `Berjalan` saat scheduler `rentals:tick` melihat `start_date` tiba.

4. **“Tunai juga punya status Menunggu Verifikasi.”**
   Tidak. Tunai langsung dari `Menunggu Pembayaran` ke `Berhasil` saat admin konfirmasi.

5. **“Kode booking dan invoice dibuat saat checkout.”**
   Tidak. Keduanya dibuat di `konfirmasiPembayaran()` setelah admin memverifikasi.

6. **“Browser yang mengubah status pembayaran.”**
   Tidak. Browser hanya polling `GET /customer/pembayaran/status`. Perubahan status dilakukan webhook, scheduler, admin, atau pengecekan kedaluwarsa di server.

7. **“Tanggal yang bertabrakan dihitung eksklusif.”**
   Tidak. Perbandingannya inklusif: `existing.start_date <= E AND existing.end_date >= S`. Satu hari yang sama tetap dianggap bentrok.

8. **“Status mobil Disewa memblokir semua tanggal lain.”**
   Tidak. `Disewa` hanya badge informasi. Yang memblokir tanggal adalah rental pemblokir pada rentang tersebut.

9. **“Nominal pembayaran boleh dikirim dari form.”**
   Tidak. `amount` selalu diambil dari `rental.total_rental` di server.

10. **“Webhook boleh langsung dipercaya.”**
    Tidak. Signature diverifikasi, lalu server memanggil Get Status Midtrans dan memakai `transaction_status` dari respons Get Status.

---

## 11. Ringkasan alur dalam satu diagram

```mermaid
flowchart TD
    A[Customer buka katalog] --> B[Pilih rentang tanggal]
    B --> C[Server cari rental beririsan + pemblokir]
    C --> D[Card tetap tampil<br/>badge Disewa/Perbaikan/Nonaktif]
    D --> E[Pilih mobil yang tersedia]
    E --> F[Pilih tanggal + cek ketersediaan]
    F -->|Tidak tersedia| B
    F -->|Tersedia| G[Simpan draft session]
    G --> H[Syarat + layanan + data diri]
    H --> I[Konfirmasi ringkasan]
    I --> J[DB transaction:<br/>rental + add_on + booking_history]
    J --> K[Pilih QRIS/Tunai]
    K --> L[DB transaction:<br/>payment + qris/cash]
    L --> M{Metode?}
    M -->|QRIS| N[Webhook settlement<br/>payment Menunggu Konfirmasi<br/>rental Menunggu Verifikasi]
    M -->|Tunai| O[Payment Menunggu Pembayaran<br/>customer bayar di garasi]
    N --> P[Admin periksa dokumen]
    O --> P
    P --> Q[Admin Konfirmasi Pembayaran]
    Q --> R[Payment Berhasil<br/>rental Pembayaran Berhasil<br/>booking code + invoice]
    R --> S[Scheduler start_date<br/>rental Berjalan + mobil Disewa]
```

---

## 12. Penutup

Kalau ingin mendalami alur ini, cara tercepat adalah membaca test fitur sambil menjalankan satu alur nyata di browser. Test memberi tahu input dan output yang diharapkan, sedangkan kode memberi tahu implementasinya. Mulailah dari `tests/Feature/PemesananMobilTest.php`, lalu lanjut ke `QrisWebhookTest.php` dan `TransaksiFilterDanRiwayatTest.php`.
