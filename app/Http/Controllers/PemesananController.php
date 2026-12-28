<?php

namespace App\Http\Controllers;

use App\Enums\CarStatus;
use App\Enums\HandoverMethod;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Http\Requests\DataDiriRequest;
use App\Http\Requests\DetailLayananRequest;
use App\Models\AddOn;
use App\Models\Car;
use App\Models\Cash;
use App\Models\Payment;
use App\Models\Rental;
use App\Services\Midtrans\MidtransClient;
use App\Services\Payment\PaymentExpiryService;
use App\Services\Rental\RentangSewa;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Mengatur seluruh alur pemesanan customer, dari detail mobil sampai pembayaran.
 *
 * Prinsip utama:
 * - Harga dan total selalu dihitung server, bukan dari input form.
 * - Sebelum ringkasan, data hanya ada di session draft.
 * - Pembuatan rental dan payment dibungkus transaksi + lock agar tidak dobel.
 */
class PemesananController extends Controller
{
    // Kunci session tempat draft pemesanan disimpan sebelum masuk database.
    private const DRAFT_KEY = 'pemesanan_draft';

    public function __construct(
        private MidtransClient $midtrans,
        private PaymentExpiryService $paymentExpiry,
        private RentangSewa $rentangSewa,
    ) {}

    /**
     * Menampilkan detail mobil yang dipilih customer (F002).
     *
     * Mobil Nonaktif atau yang sudah di-soft-delete tidak ditemukan (404).
     */
    public function detailCar(Request $request, Car $mobil): View
    {
        // Query ulang dengan scope katalog agar mobil nonaktif tidak bisa dibuka lewat URL langsung.
        $mobil = Car::tampilDiKatalog()->findOrFail($mobil->car_id);
        $mobil->load(['fotos', 'fotoUtama']);

        $tanggalMulai = $request->string('tanggal-mulai')->toString();
        $tanggalSelesai = $request->string('tanggal-selesai')->toString();
        $jamMulai = $this->jamMulaiDariRequest($request);

        return view('customer.detail-mobil', [
            'mobil' => $mobil,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'jamMulai' => $jamMulai,
            'dapatDipesan' => $this->mobilDapatDipesan($mobil, $tanggalMulai, $jamMulai, $tanggalSelesai),
        ]);
    }

    /**
     * Menentukan apakah tombol "Pilih Car" di halaman detail bisa dipakai.
     *
     * Tanggal/jam yang kosong atau tidak valid sengaja dianggap boleh; validasi
     * yang sebenarnya dilakukan di langkah pilih tanggal dan cek ketersediaan.
     */
    private function mobilDapatDipesan(Car $mobil, string $mulai, string $jamMulai, string $selesai): bool
    {
        if ($mobil->status === CarStatus::Perbaikan->value) {
            return false;
        }

        if ($mulai === '' || $selesai === '') {
            return true;
        }

        try {
            $rentang = $this->rentangSewa->hitung($mulai, $jamMulai === '' ? '00:00' : $jamMulai, $selesai);
        } catch (Throwable) {
            return true;
        }

        return $mobil->tersediaUntukRentang($rentang['start'], $rentang['end']);
    }

    /**
     * Memvalidasi tanggal, mengecek ketersediaan, lalu menyimpan draft (C-08).
     *
     * Tanggal dipilih di katalog, lalu dikirim dari detail mobil. Kalau mobil
     * tidak tersedia, customer dikembalikan ke detail mobil dengan modal S-01.
     * Kalau tersedia, data tanggal disimpan di session, belum di tabel rental.
     */
    public function ketersediaanCar(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:car,car_id'],
            'tanggal-mulai' => ['required', 'date_format:Y-m-d'],
            'jam-mulai' => ['required', 'date_format:H:i'],
            'tanggal-selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal-mulai'],
        ]);

        $mobil = Car::tampilDiKatalog()->findOrFail($validated['id']);
        $rentang = $this->rentangSewa->hitung(
            $validated['tanggal-mulai'],
            $validated['jam-mulai'],
            $validated['tanggal-selesai'],
        );
        $start = $rentang['start'];
        $end = $rentang['end'];
        $durasi = $rentang['duration'];

        if ($start->isBefore(now())) {
            throw ValidationException::withMessages([
                'tanggal-mulai' => 'Waktu mulai tidak boleh di masa lalu.',
            ]);
        }

        // Pengecekan ulang di server, bukan hanya mengandalkan badge di katalog.
        if (! $this->mobilTersedia($mobil, $start, $end)) {
            return redirect()->route('customer.detail-mobil', [
                'mobil' => $mobil->car_id,
                'tanggal-mulai' => $validated['tanggal-mulai'],
                'tanggal-selesai' => $validated['tanggal-selesai'],
                'jam-mulai' => $validated['jam-mulai'],
            ])->with('modal_tidak_tersedia', [
                'nama_mobil' => $mobil->merk.' '.$mobil->nama_mobil,
                'tanggal_mulai' => $start->format('d M Y H:i'),
                'tanggal_selesai' => $end->format('d M Y H:i'),
            ]);
        }

        // Kalau customer berganti mobil, draft lama dibuang agar data tidak tercampur.
        if ($this->draft('car_id') !== $mobil->car_id) {
            $this->resetDraft(['car_id' => $mobil->car_id]);
        }

        $this->simpanDraft([
            'car_id' => $mobil->car_id,
            'start_date' => $start->toDateTimeString(),
            'end_date' => $end->toDateTimeString(),
            'duration' => $durasi,
            'price_per_day' => $mobil->harga_sewa,
            'subtotal' => $durasi * $mobil->harga_sewa,
            'tanggal_mulai' => $validated['tanggal-mulai'],
            'tanggal_selesai' => $validated['tanggal-selesai'],
            'jam_mulai' => $validated['jam-mulai'],
        ]);

        return view('customer.ketersediaan-mobil', [
            'mobil' => $mobil,
            'tanggalMulai' => $start->format('d M Y H:i'),
            'tanggalSelesai' => $end->format('d M Y H:i'),
            'tanggalMulaiInput' => $validated['tanggal-mulai'],
            'tanggalSelesaiInput' => $validated['tanggal-selesai'],
            'jamMulai' => $validated['jam-mulai'],
            'durasi' => $durasi.' hari',
            'estimasiBiaya' => $this->rupiah($durasi * $mobil->harga_sewa),
        ]);
    }

    /**
     * Menampilkan syarat dan ketentuan (C-09).
     *
     * Hanya bisa dibuka bila draft sudah punya mobil; kalau tidak, kembali ke katalog.
     */
    public function syarat(): View|RedirectResponse
    {
        if (! $this->draft('car_id')) {
            return redirect()->route('customer.katalog');
        }
        $denda_terlambat = $this->rupiah(Car::find($this->draft('car_id'))->nominal_denda);

        return view('customer.syarat-dan-ketentuan', [
            'draft' => $this->draft(),
            'denda_terlambat' => $denda_terlambat,
        ]);
    }

    /**
     * Mencatat persetujuan syarat ke draft (C-09).
     */
    public function syaratStore(Request $request): RedirectResponse
    {
        $request->validate(['setuju_syarat' => ['required', 'accepted']]);

        $this->simpanDraft(['terms_accepted_at' => now()->toDateTimeString()]);

        return redirect()->route('customer.pilihan-layanan');
    }

    /**
     * Menampilkan pilihan layanan: dengan sopir atau lepas kunci (C-10).
     */
    public function pilihanLayanan(): View
    {
        return view('customer.pilihan-layanan');
    }

    /**
     * Menyimpan pilihan layanan ke draft lalu mengarahkan ke form detailnya (C-10).
     */
    public function pilihanLayananStore(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'layanan' => ['required', 'in:dengan-sopir,lepas-kunci'],
        ]);

        $this->simpanDraft(['self_driver' => $validated['layanan'] === 'lepas-kunci']);

        return redirect()->route(
            $validated['layanan'] === 'lepas-kunci'
                ? 'customer.detail-layanan.lepas-kunci'
                : 'customer.detail-layanan.sopir'
        );
    }

    /**
     * Menampilkan form detail layanan dengan sopir (C-11).
     *
     * Kalau draft bukan "dengan sopir", customer dikembalikan ke pilihan layanan.
     */
    public function detailLayananSopir(): View|RedirectResponse
    {
        if ($this->draft('self_driver') !== false) {
            return redirect()->route('customer.pilihan-layanan');
        }

        return view('customer.detail-layanan-sopir');
    }

    /**
     * Menampilkan form detail layanan lepas kunci (C-11).
     *
     * Kalau draft bukan "lepas kunci", customer dikembalikan ke pilihan layanan.
     */
    public function detailLayananLepasKunci(): View|RedirectResponse
    {
        if ($this->draft('self_driver') !== true) {
            return redirect()->route('customer.pilihan-layanan');
        }

        return view('customer.detail-layanan-lepas-kunci');
    }

    /**
     * Menyimpan detail layanan dan menghitung total dari server (C-11).
     *
     * Biaya sopir = tarif config x durasi. Total tidak pernah diambil dari input
     * customer, sehingga nominal tidak bisa dimanipulasi lewat form.
     */
    public function detailLayananStore(DetailLayananRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $selfDriver = $validated['layanan'] === 'lepas-kunci';
        $handoverMethod = null;
        $pickupPoint = null;

        if ($selfDriver) {
            $handoverMethod = $validated['metode_penerimaan'] === 'diantar'
                ? HandoverMethod::Diantar
                : HandoverMethod::AmbilDiGarasi;
            $pickupPoint = $validated['lokasi_pengantaran'] ?? null;
        } else {
            $pickupPoint = $validated['alamat_penjemputan'];
        }

        // Dengan sopir: alamat penjemputan wajib, tanpa metode serah terima.
        // Lepas kunci: bisa diantar (alamat wajib) atau diambil di garasi.
        $driverFee = $selfDriver ? 0 : (int) config('rental.driver_fee_per_day') * (int) $this->draft('duration');
        $subtotal = (int) $this->draft('subtotal');

        $this->simpanDraft([
            'self_driver' => $selfDriver,
            'handover_method' => $handoverMethod?->value,
            'pickup_point' => $pickupPoint,
            'driver_fee' => $driverFee,
            'total_rental' => $subtotal + $driverFee,
        ]);

        return redirect()->route('customer.data-diri');
    }

    /**
     * Menampilkan form data diri dan unggah dokumen (C-12).
     *
     * Nilai awal diambil dari draft bila sudah pernah diisi, atau dari profil akun.
     */
    public function dataDiri(Request $request): View|RedirectResponse
    {
        if (! $this->draft('car_id')) {
            return redirect()->route('customer.katalog');
        }

        return view('customer.data-diri', [
            'namaPenyewa' => $this->draft('customer.nama_lengkap') ?? $request->user()->name,
            'nomorHpPenyewa' => $this->draft('customer.nomor_hp') ?? $request->user()->no_hp,
            'selfDriver' => $this->draft('self_driver'),
            'dokumenDraft' => [
                'ktp' => $this->draft('customer.foto_ktp'),
                'sim' => $this->draft('customer.foto_sim'),
                'selfie' => $this->draft('customer.swafoto'),
            ],
        ]);
    }

    /**
     * Menyimpan data diri dan dokumen privat ke draft (C-12).
     *
     * NIK dienkripsi di session, foto disimpan di disk local (tidak publik).
     * Saat customer kembali dari Ringkasan, berkas yang tidak diganti tetap
     * dipakai; file lama baru dihapus ketika ada file pengganti yang berhasil
     * disimpan agar dokumen tidak hilang bila penyimpanan gagal.
     */
    public function dataDiriStore(DataDiriRequest $request): RedirectResponse
    {
        if (! $this->draft('car_id')) {
            return redirect()->route('customer.katalog');
        }

        $draftCustomer = $this->draft('customer', []);
        $validated = $request->validated();

        $customer = [
            'nama_lengkap' => $validated['nama_lengkap'],
            'nomor_hp' => $validated['nomor_hp'],
            'nik' => Crypt::encryptString($validated['nik']),
        ];

        // Field form => [kunci draft, folder penyimpanan].
        $dokumen = [
            'foto_ktp' => ['foto_ktp', 'verifikasi/ktp'],
            'foto_sim' => ['foto_sim', 'verifikasi/sim'],
            'swafoto' => ['swafoto', 'verifikasi/selfie'],
        ];

        foreach ($dokumen as $field => [$kunci, $folder]) {
            $fileBaru = $request->file($field);
            $pathLama = $draftCustomer[$kunci] ?? null;

            if ($fileBaru === null) {
                // Tidak memilih file baru: pertahankan dokumen yang sudah ada di draft.
                $customer[$kunci] = $pathLama;

                continue;
            }

            $customer[$kunci] = $fileBaru->store($folder, 'local');

            // Hapus file lama setelah file baru tersimpan agar tidak ada file yatim.
            if (filled($pathLama)) {
                Storage::disk('local')->delete($pathLama);
            }
        }

        $this->simpanDraft(['customer' => $customer]);

        return redirect()->route('customer.ringkasan-pemesanan');
    }

    /**
     * Menampilkan dokumen verifikasi dari draft saat customer masih mengisi form (C-12).
     *
     * File dibaca dari disk private dan di-stream, jadi tidak bisa diakses lewat URL publik.
     */
    public function dokumenDraft(string $jenis): BinaryFileResponse
    {
        $kunci = match ($jenis) {
            'ktp' => 'customer.foto_ktp',
            'sim' => 'customer.foto_sim',
            'selfie' => 'customer.swafoto',
            default => abort(404),
        };

        $path = $this->draft($kunci);
        $disk = Storage::disk('local');

        abort_unless(filled($path) && $disk->exists($path), 404);

        $response = response()->file($disk->path($path), [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
        ]);
        $response->headers->set('Cache-Control', 'no-store', true);

        return $response;
    }

    /**
     * Menampilkan ringkasan pemesanan sebelum customer konfirmasi (C-13).
     *
     * Kalau draft belum lengkap, customer dikembalikan ke katalog.
     */
    public function ringkasan(Request $request): View|RedirectResponse
    {
        if (! $this->draftLengkap()) {
            return redirect()->route('customer.katalog');
        }

        return view('customer.ringkasan-pemesanan', [
            'ringkasan' => $this->ringkasanData(),
            'namaPenyewa' => $this->draft('customer.nama_lengkap'),
            'nomorHpPenyewa' => $this->draft('customer.nomor_hp'),
        ]);
    }

    /**
     * Membuat rental + add_on + booking_history secara atomik dari draft (C-13).
     *
     * Ini titik pertama yang menulis ke database. Semua harga diambil dari draft
     * yang dihitung server, bukan dari input form. Kode booking dan invoice
     * sengaja belum dibuat; keduanya terbit saat admin mengonfirmasi pembayaran.
     */
    public function ringkasanStore(Request $request): RedirectResponse
    {
        if (! $this->draftLengkap()) {
            return redirect()->route('customer.katalog');
        }

        $draft = $this->draft();

        // Transaksi + lock mencegah dua customer memesan mobil yang sama pada saat bersamaan.
        $rental = DB::transaction(function () use ($draft, $request): Rental {
            $mobil = Car::whereKey($draft['car_id'])->lockForUpdate()->firstOrFail();
            $start = Carbon::parse($draft['start_date']);
            $end = Carbon::parse($draft['end_date']);

            // Cek ulang di dalam transaksi, setelah baris mobil terkunci.
            if (! $this->mobilTersedia($mobil, $start, $end)) {
                abort(409, 'Car tidak tersedia pada tanggal yang dipilih.');
            }

            // Snapshot harga disimpan agar riwayat tidak berubah bila tarif mobil berubah.
            $rental = Rental::create([
                'trx_code' => $this->kodeTransaksi(),
                'account_id' => $request->user()->account_id,
                'car_id' => $mobil->car_id,
                'start_date' => $start,
                'end_date' => $end,
                'duration' => $draft['duration'],
                'price_per_day' => $draft['price_per_day'],
                'subtotal' => $draft['subtotal'],
                'total_rental' => $draft['total_rental'],
                'late_fee' => 0,
                'late_fee_per_hour' => (int) ($mobil->nominal_denda ?? 0),
                'self_driver' => $draft['self_driver'],
                'customer_name' => $draft['customer']['nama_lengkap'],
                'customer_nik' => Crypt::decryptString($draft['customer']['nik']),
                'customer_phone' => $draft['customer']['nomor_hp'],
                'customer_ktp_photo' => $draft['customer']['foto_ktp'],
                'customer_sim_photo' => $draft['customer']['foto_sim'],
                'customer_selfie_photo' => $draft['customer']['swafoto'],
                'terms_accepted_at' => $draft['terms_accepted_at'],
                'status' => RentalStatus::MenungguPembayaran,
                'expires_at' => now()->addMinutes((int) config('rental.pending_ttl_minutes')),
            ]);

            AddOn::create([
                'rental_id' => $rental->rental_id,
                'handover_method' => $draft['handover_method'],
                'pickup_point' => $draft['pickup_point'],
                'driver_fee' => $draft['driver_fee'],
            ]);

            // History pertama: pesanan dibuat dan masih menunggu pembayaran.
            $rental->bookingHistories()->create([
                'sequence_no' => 1,
                'status' => RentalStatus::MenungguPembayaran,
                'changed_by' => $request->user()->account_id,
                'note' => 'Pemesanan dibuat',
                'changed_at' => now(),
            ]);

            return $rental;
        });

        // Draft tidak diperlukan lagi setelah rental tersimpan.
        session()->forget(self::DRAFT_KEY);
        session(['pemesanan_terakhir' => $rental->rental_id]);

        return redirect()->route('customer.pilihan-pembayaran');
    }

    /**
     * Menampilkan pilihan metode pembayaran QRIS atau Tunai (C-14).
     *
     * Halaman ini belum membuat payment. Payment dibuat saat customer membuka
     * halaman QRIS atau Tunai.
     */
    public function pilihanPembayaran(): View|RedirectResponse
    {
        $rental = Rental::query()
            ->with('mobil.fotoUtama')
            ->where('account_id', auth()->id())
            ->find(session('pemesanan_terakhir'));

        if (! $rental) {
            return redirect()->route('customer.katalog');
        }

        // Bisa saja batas waktu lewat saat customer masih di halaman ini.
        $this->paymentExpiry->batalkanJikaKedaluwarsa($rental);
        $rental->refresh();

        if ($rental->status === RentalStatus::Dibatalkan) {
            return redirect()->route('customer.beranda')
                ->with('error', 'Pembayaran gagal: batas waktu pembayaran habis. Pesanan dibatalkan otomatis.');
        }

        return view('customer.pilihan-pembayaran', [
            'ringkasan' => $this->ringkasanDariRental($rental),
            'batasWaktuQris' => $this->batasWaktuLabel(PaymentMethod::QRIS),
            'batasWaktuTunai' => $this->batasWaktuLabel(PaymentMethod::Tunai),
        ]);
    }

    /**
     * Menampilkan halaman QRIS, membuat payment bila belum ada (C-15).
     */
    public function pembayaranQris(Request $request): View|RedirectResponse
    {
        return $this->tampilkanPembayaran(PaymentMethod::QRIS, $request);
    }

    /**
     * Mengembalikan status pembayaran untuk polling halaman customer (C-15/C-16).
     *
     * Endpoint ini hanya membaca status. Perubahan status tetap dilakukan oleh
     * webhook, scheduler, atau admin; satu-satunya aksi di sini adalah membatalkan
     * rental yang payment-nya sudah kedaluwarsa.
     */
    public function statusPembayaran(Request $request): JsonResponse
    {
        $rentalId = $request->integer('id') ?: session('pemesanan_terakhir');

        // Batasi ke rental milik customer yang login agar tidak bisa melihat rental orang lain.
        $rental = $request->user()->rentals()->find($rentalId);

        if (! $rental) {
            return response()->json(['message' => 'Transaksi tidak ditemukan.'], 404);
        }

        $payment = $rental->payments()
            ->where('type', PaymentType::Sewa)
            ->orderByDesc('payment_id')
            ->first();

        if (! $payment) {
            return response()->json(['message' => 'Pembayaran tidak ditemukan.'], 404);
        }

        if ($this->paymentExpiry->paymentSudahKedaluwarsa($payment)
            && $this->paymentExpiry->batalkanJikaKedaluwarsa($rental)) {
            session()->flash('error', 'Pembayaran gagal: batas waktu pembayaran habis. Pesanan dibatalkan otomatis.');
            $payment->refresh();
            $rental->refresh();
        }

        $kedaluwarsa = $payment->status === PaymentStatus::Kadaluarsa
            || $rental->status === RentalStatus::Dibatalkan;

        return response()->json([
            'status' => $payment->status->value,
            // "paid" berarti uang sudah diterima gateway; secara bisnis masih menunggu admin.
            'paid' => in_array($payment->status, [PaymentStatus::MenungguKonfirmasi, PaymentStatus::Berhasil], true),
            'expired' => $kedaluwarsa,
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'redirect_url' => route('customer.beranda'),
        ]);
    }

    /**
     * Menampilkan halaman Tunai, membuat payment bila belum ada (C-16).
     */
    public function pembayaranTunai(Request $request): View|RedirectResponse
    {
        return $this->tampilkanPembayaran(PaymentMethod::Tunai, $request);
    }

    /**
     * Logika bersama halaman QRIS dan Tunai: cek status, cegah payment ganda,
     * lalu buat payment bila memang belum ada.
     */
    private function tampilkanPembayaran(PaymentMethod $metode, Request $request): View|RedirectResponse
    {
        $rentalId = $request->integer('id') ?: session('pemesanan_terakhir');

        $rental = Rental::query()
            ->with(['payments.qris', 'payments.cash'])
            ->where('account_id', auth()->id())
            ->find($rentalId);

        // QRIS masih boleh dibuka saat Menunggu Verifikasi (mis. customer me-refresh
        // halaman setelah membayar). Tunai hanya boleh saat Menunggu Pembayaran.
        $statusDiperbolehkan = $metode === PaymentMethod::QRIS
            ? [RentalStatus::MenungguPembayaran, RentalStatus::MenungguVerifikasi]
            : [RentalStatus::MenungguPembayaran];

        if (! $rental || ! in_array($rental->status, $statusDiperbolehkan, true)) {
            return redirect()->route('customer.katalog');
        }

        if ($request->filled('id')) {
            session(['pemesanan_terakhir' => $rental->rental_id]);
        }

        // Satu rental hanya boleh punya satu payment Sewa aktif. Kalau sudah ada,
        // payment itu dipakai ulang agar tidak membuat QR/kode tunai ganda.
        $payment = $rental->payments->first(fn (Payment $item): bool => $item->type === PaymentType::Sewa
            && in_array($item->status, [PaymentStatus::MenungguPembayaran, PaymentStatus::MenungguKonfirmasi], true));

        // Kalau customer pindah halaman metode, arahkan ke metode payment yang sudah dibuat.
        if ($payment && $payment->method !== $metode) {
            return redirect()->route(
                $payment->method === PaymentMethod::QRIS
                    ? 'customer.pembayaran-qris'
                    : 'customer.pembayaran-tunai'
            );
        }

        // Batas waktu lewat: batalkan rental sebelum customer melihat halaman pembayaran.
        if ($payment && $this->paymentExpiry->paymentSudahKedaluwarsa($payment)) {
            $this->paymentExpiry->batalkanJikaKedaluwarsa($rental);
            $rental->refresh();

            if ($rental->status === RentalStatus::Dibatalkan) {
                return redirect()->route('customer.beranda')
                    ->with('error', 'Pembayaran gagal: batas waktu pembayaran habis. Pesanan dibatalkan otomatis.');
            }
        }

        if ($rental->status === RentalStatus::MenungguVerifikasi && $payment === null) {
            return redirect()->route('customer.katalog');
        }

        // QRIS memanggil Midtrans, jadi kegagalan API ditangkap agar customer bisa mencoba lagi.
        if ($payment === null && $metode === PaymentMethod::QRIS) {
            try {
                $payment = $this->buatPaymentSewa($rental, $metode);
            } catch (Throwable) {
                return redirect()->route('customer.pilihan-pembayaran')
                    ->with('error', 'Gagal membuat pembayaran QRIS. Silakan coba lagi.');
            }
        }

        // Tunai belum punya payment, atau QRIS lolos pengecekan di atas.
        $payment ??= $this->buatPaymentSewa($rental, $metode);
        $totalBiaya = $this->rupiah($rental->total_rental);
        $sisaWaktu = $this->formatSisaWaktu($payment->expires_at);

        if ($metode === PaymentMethod::QRIS) {
            return view('customer.pembayaran-qris', [
                'qrUrl' => $payment->qris?->qr_code,
                'totalBiaya' => $totalBiaya,
                'sisaWaktu' => $sisaWaktu,
                'waktuBerakhir' => $payment->expires_at?->toIso8601String(),
                'rentalId' => $rental->rental_id,
                'pembayaranDiterima' => in_array(
                    $payment->status,
                    [PaymentStatus::MenungguKonfirmasi, PaymentStatus::Berhasil],
                    true,
                ),
            ]);
        }

        return view('customer.pembayaran-tunai', [
            'kodePembayaran' => $payment->cash?->payment_code ?? '-',
            'totalBiaya' => $totalBiaya,
            'sisaWaktu' => $sisaWaktu,
            'waktuBerakhir' => $payment->expires_at?->toIso8601String(),
            'batasWaktuLabel' => $this->batasWaktuLabel(PaymentMethod::Tunai),
            'rentalId' => $rental->rental_id,
        ]);
    }

    /**
     * Membuat payment Sewa beserta detail QRIS/Tunai dalam satu transaksi.
     *
     * Nominal selalu `total_rental` dari database. `rental.expires_at` disamakan
     * dengan `payment.expires_at` supaya pemblokir tanggal dan auto-cancel
     * memakai batas waktu yang sama.
     */
    private function buatPaymentSewa(Rental $rental, PaymentMethod $metode): Payment
    {
        return DB::transaction(function () use ($rental, $metode): Payment {
            // Kunci rental agar dua request bersamaan tidak membuat dua payment aktif.
            $rentalTerkunci = Rental::whereKey($rental->rental_id)->lockForUpdate()->firstOrFail();

            $aktif = $rentalTerkunci->payments()
                ->where('type', PaymentType::Sewa)
                ->whereIn('status', [PaymentStatus::MenungguPembayaran, PaymentStatus::MenungguKonfirmasi])
                ->first();

            if ($aktif) {
                return $aktif;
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

            if ($metode === PaymentMethod::QRIS) {
                // qr_ref harus unik per percobaan charge; dipakai Midtrans sebagai order_id.
                $qrRef = sprintf(
                    '%s-%d-%s',
                    $rentalTerkunci->trx_code,
                    now()->timestamp,
                    Str::upper(Str::random(6)),
                );

                $mobil = $rentalTerkunci->mobil;
                $driverFee = (int) ($rentalTerkunci->addOn?->driver_fee ?? 0);
                $itemDetails = [[
                    'id' => 'RENTAL-'.$rentalTerkunci->trx_code,
                    'price' => $rentalTerkunci->subtotal,
                    'quantity' => 1,
                    'name' => 'Sewa '.($mobil ? $mobil->merk.' '.$mobil->nama_mobil : 'Mobil'),
                ]];

                if ($driverFee > 0) {
                    $itemDetails[] = [
                        'id' => 'DRIVER',
                        'price' => $driverFee,
                        'quantity' => 1,
                        'name' => 'Biaya sopir',
                    ];
                }

                try {
                    $response = $this->midtrans->chargeQris(
                        $qrRef,
                        $rentalTerkunci->total_rental,
                        (int) config('rental.qris_ttl_minutes'),
                        [
                            'first_name' => $rentalTerkunci->customer_name,
                            'phone' => $rentalTerkunci->customer_phone,
                        ],
                        $itemDetails,
                    );
                } catch (Throwable) {
                    throw new RuntimeException('Gagal membuat pembayaran QRIS.');
                }

                $qrUrl = collect($response['actions'] ?? [])
                    ->firstWhere('name', 'generate-qr-code')['url'] ?? null;

                // Tanpa URL QR, payment QRIS tidak bisa ditampilkan ke customer.
                if (! filled($qrUrl)) {
                    throw new RuntimeException('URL QR Midtrans tidak ditemukan.');
                }

                // raw_payload menyimpan respons terakhir untuk audit/debug.
                $payment->qris()->create([
                    'qr_ref' => $qrRef,
                    'qr_code' => $qrUrl,
                    'raw_payload' => $response,
                ]);
            } else {
                // Tunai tidak memanggil Midtrans; cukup kode unik untuk dicocokkan admin di garasi.
                $payment->cash()->create(['payment_code' => $this->kodePembayaranTunai()]);
            }

            return $payment;
        });
    }

    /**
     * Batas waktu pembayaran sesuai metode: QRIS 10 menit, Tunai 3 jam.
     *
     * `cash_ttl_minutes` dipakai lebih dulu bila diisi, misalnya untuk demo/testing.
     */
    private function batasBayar(PaymentMethod $metode): Carbon
    {
        if ($metode === PaymentMethod::QRIS) {
            return now()->addMinutes((int) config('rental.qris_ttl_minutes'));
        }

        $menitTunai = config('rental.cash_ttl_minutes');

        if (filled($menitTunai)) {
            return now()->addMinutes((int) $menitTunai);
        }

        return now()->addHours((int) config('rental.cash_ttl_hours'));
    }

    private function batasWaktuLabel(PaymentMethod $metode): string
    {
        if ($metode === PaymentMethod::QRIS) {
            return (int) config('rental.qris_ttl_minutes').' menit';
        }

        $menitTunai = config('rental.cash_ttl_minutes');

        if (filled($menitTunai)) {
            return (int) $menitTunai.' menit';
        }

        return (int) config('rental.cash_ttl_hours').' jam';
    }

    private function formatSisaWaktu(?Carbon $expiresAt): string
    {
        if (! $expiresAt) {
            return '00:00:00';
        }

        $detik = max(0, (int) now()->diffInSeconds($expiresAt, false));
        $jam = intdiv($detik, 3600);
        $menit = intdiv($detik % 3600, 60);
        $detik = $detik % 60;

        return sprintf('%02d:%02d:%02d', $jam, $menit, $detik);
    }

    /**
     * Helper draft: membaca seluruh draft atau satu nilai dengan dot notation.
     *
     * Draft disimpan di session, bukan database, sampai customer menekan konfirmasi.
     */
    private function draft(?string $key = null, mixed $default = null): mixed
    {
        $draft = session(self::DRAFT_KEY, []);

        if ($key === null) {
            return $draft;
        }

        return data_get($draft, $key, $default);
    }

    /**
     * Menggabungkan data baru ke draft tanpa menghapus isian langkah sebelumnya.
     *
     * @param  array<string, mixed>  $data
     */
    private function simpanDraft(array $data): void
    {
        session([self::DRAFT_KEY => array_replace_recursive($this->draft(), $data)]);
    }

    /**
     * Mengganti seluruh draft, dipakai saat customer berpindah mobil.
     *
     * @param  array<string, mixed>  $data
     */
    private function resetDraft(array $data): void
    {
        session([self::DRAFT_KEY => $data]);
    }

    /**
     * Membaca jam mulai dari request dengan dukungan dua gaya nama parameter.
     */
    private function jamMulaiDariRequest(Request $request): string
    {
        $jamMulai = $request->string('jam-mulai')->trim()->toString();

        if ($jamMulai === '') {
            $jamMulai = $request->string('jam_mulai')->trim()->toString();
        }

        return $jamMulai;
    }

    /**
     * Cek ketersediaan satu mobil lewat scope yang sama dengan katalog.
     */
    private function mobilTersedia(Car $mobil, Carbon $start, Carbon $end): bool
    {
        return Car::query()
            ->whereKey($mobil->car_id)
            ->tersediaUntuk($start, $end)
            ->exists();
    }

    /**
     * Memastikan draft sudah berisi semua data wajib sebelum membuat rental.
     */
    private function draftLengkap(): bool
    {
        return $this->draft('car_id') !== null
            && $this->draft('customer.nama_lengkap') !== null
            && $this->draft('customer.foto_ktp') !== null
            && $this->draft('customer.foto_sim') !== null
            && $this->draft('customer.swafoto') !== null
            && $this->draft('total_rental') !== null
            && $this->draft('terms_accepted_at') !== null;
    }

    /**
     * Menyusun data tampilan ringkasan dari draft (belum ada rental di database).
     *
     * @return array<string, mixed>
     */
    private function ringkasanData(): array
    {
        $mobil = Car::findOrFail($this->draft('car_id'));
        $durasi = (int) $this->draft('duration');
        $driverFee = (int) $this->draft('driver_fee');

        return [
            'foto' => $mobil->fotoUtama?->path_foto,
            'nama_mobil' => $mobil->merk.' '.$mobil->nama_mobil,
            'harga_mobil' => $this->rupiah($mobil->harga_sewa),
            'tanggal' => Carbon::parse($this->draft('start_date'))->format('d M Y H:i')
                .' – '.Carbon::parse($this->draft('end_date'))->format('d M Y H:i'),
            'durasi' => $durasi.' hari',
            'layanan' => $this->draft('self_driver') ? 'Lepas Kunci' : 'Dengan Sopir',
            'penerimaan' => $this->draft('handover_method') ?? 'Dijemput sopir',
            'lokasi' => $this->draft('pickup_point') ?? '-',
            'biaya_sewa' => $this->rupiah((int) $this->draft('subtotal')),
            'biaya_tambahan' => $this->rupiah($driverFee),
            'total_biaya' => $this->rupiah((int) $this->draft('total_rental')),
        ];
    }

    /**
     * Menyusun data tampilan ringkasan dari rental yang sudah tersimpan.
     *
     * @return array<string, mixed>
     */
    private function ringkasanDariRental(Rental $rental): array
    {
        return [
            'foto' => $rental->mobil?->fotoUtama?->path_foto,
            'nama_mobil' => $rental->mobil ? $rental->mobil->merk.' '.$rental->mobil->nama_mobil : '-',
            'harga_mobil' => $this->rupiah($rental->price_per_day),
            'tanggal' => $rental->start_date->format('d M Y H:i').' – '.$rental->end_date->format('d M Y H:i'),
            'durasi' => $rental->duration.' hari',
            'layanan' => $rental->self_driver ? 'Lepas Kunci' : 'Dengan Sopir',
            'penerimaan' => $rental->addOn?->handover_method?->value ?? 'Dijemput sopir',
            'lokasi' => $rental->addOn?->pickup_point ?? '-',
            'biaya_sewa' => $this->rupiah($rental->subtotal),
            'biaya_tambahan' => $this->rupiah($rental->addOn?->driver_fee ?? 0),
            'total_biaya' => $this->rupiah($rental->total_rental),
        ];
    }

    private function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    /**
     * Membuat kode transaksi TRX-000001 yang unik.
     */
    private function kodeTransaksi(): string
    {
        do {
            $kode = 'TRX-'.str_pad((string) ((int) Rental::query()->max('rental_id') + 1), 6, '0', STR_PAD_LEFT);
        } while (Rental::where('trx_code', $kode)->exists());

        return $kode;
    }

    /**
     * Membuat kode Tunai unik TNI-XXXX-XXXX yang selalu campuran huruf dan angka.
     */
    private function kodePembayaranTunai(): string
    {
        $alfabet = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

        do {
            $isi = '';

            for ($i = 0; $i < 8; $i++) {
                $isi .= $alfabet[random_int(0, strlen($alfabet) - 1)];
            }

            $kode = 'TNI-'.substr($isi, 0, 4).'-'.substr($isi, 4, 4);
        } while (
            ! preg_match('/[A-Z]/', $isi)
            || ! preg_match('/[0-9]/', $isi)
            || Cash::where('payment_code', $kode)->exists()
        );

        return $kode;
    }
}
