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
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class PemesananController extends Controller
{
    private const DRAFT_KEY = 'pemesanan_draft';

    public function __construct(
        private MidtransClient $midtrans,
        private PaymentExpiryService $paymentExpiry,
    ) {}

    /**
     * Display the selected car detail (F002).
     */
    public function detailCar(Request $request, Car $mobil): View
    {
        $mobil = Car::tampilDiKatalog()->findOrFail($mobil->car_id);
        $mobil->load(['fotos', 'fotoUtama']);

        $tanggalMulai = $request->string('tanggal-mulai')->toString();
        $tanggalSelesai = $request->string('tanggal-selesai')->toString();

        return view('customer.detail-mobil', [
            'mobil' => $mobil,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'dapatDipesan' => $this->mobilDapatDipesan($mobil, $tanggalMulai, $tanggalSelesai),
        ]);
    }

    private function mobilDapatDipesan(Car $mobil, string $mulai, string $selesai): bool
    {
        if ($mobil->status === CarStatus::Perbaikan->value) {
            return false;
        }

        if ($mulai === '' || $selesai === '') {
            return true;
        }

        try {
            $start = Carbon::createFromFormat('!Y-m-d', $mulai)->startOfDay();
            $end = Carbon::createFromFormat('!Y-m-d', $selesai)->endOfDay();
        } catch (Throwable) {
            return true;
        }

        if ($end->lessThan($start)) {
            return true;
        }

        return $mobil->tersediaUntukRentang($start, $end);
    }

    /**
     * Display the date picker (C-07).
     */
    public function pilihTanggal(Request $request): View
    {
        $mobil = Car::tampilDiKatalog()->findOrFail($request->integer('id'));

        if ($this->draft('car_id') !== $mobil->car_id) {
            $this->resetDraft(['car_id' => $mobil->car_id]);
        }

        $tanggalMulai = $request->string('tanggal-mulai')->toString();
        $tanggalSelesai = $request->string('tanggal-selesai')->toString();
        $durasi = null;
        $estimasiBiaya = null;

        if ($tanggalMulai !== '' && $tanggalSelesai !== '') {
            $start = Carbon::parse($tanggalMulai)->startOfDay();
            $end = Carbon::parse($tanggalSelesai)->endOfDay();
            $durasi = $this->hitungDurasi($start, $end);
            $estimasiBiaya = $this->rupiah($durasi * $mobil->harga_sewa);
        }

        return view('customer.pilih-tanggal', [
            'mobil' => $mobil,
            'tanggalMulai' => $tanggalMulai,
            'tanggalSelesai' => $tanggalSelesai,
            'durasi' => $durasi,
            'estimasiBiaya' => $estimasiBiaya,
            'modalTidakTersedia' => session()->pull('modal_tidak_tersedia'),
        ]);
    }

    /**
     * Check availability and keep the booking draft (C-08).
     */
    public function ketersediaanCar(Request $request): View|RedirectResponse
    {
        $validated = $request->validate([
            'id' => ['required', 'integer', 'exists:car,car_id'],
            'tanggal-mulai' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'tanggal-selesai' => ['required', 'date_format:Y-m-d', 'after_or_equal:tanggal-mulai'],
        ]);

        $mobil = Car::tampilDiKatalog()->findOrFail($validated['id']);
        $start = Carbon::parse($validated['tanggal-mulai'])->startOfDay();
        $end = Carbon::parse($validated['tanggal-selesai'])->endOfDay();
        $durasi = $this->hitungDurasi($start, $end);

        if (! $this->mobilTersedia($mobil, $start, $end)) {
            return redirect()->route('customer.pilih-tanggal', [
                'id' => $mobil->car_id,
                'tanggal-mulai' => $validated['tanggal-mulai'],
                'tanggal-selesai' => $validated['tanggal-selesai'],
            ])->with('modal_tidak_tersedia', [
                'nama_mobil' => $mobil->merk.' '.$mobil->nama_mobil,
                'tanggal_mulai' => $start->format('d M Y'),
                'tanggal_selesai' => $end->format('d M Y'),
            ]);
        }

        $this->simpanDraft([
            'car_id' => $mobil->car_id,
            'start_date' => $start->toDateTimeString(),
            'end_date' => $end->toDateTimeString(),
            'duration' => $durasi,
            'price_per_day' => $mobil->harga_sewa,
            'subtotal' => $durasi * $mobil->harga_sewa,
        ]);

        return view('customer.ketersediaan-mobil', [
            'mobil' => $mobil,
            'tanggalMulai' => $start->toDateString(),
            'tanggalSelesai' => $end->toDateString(),
            'durasi' => $durasi.' hari',
            'estimasiBiaya' => $this->rupiah($durasi * $mobil->harga_sewa),
        ]);
    }

    /**
     * Display the terms and conditions (C-09).
     */
    public function syarat(): View|RedirectResponse
    {
        if (! $this->draft('car_id')) {
            return redirect()->route('customer.katalog');
        }

        return view('customer.syarat-dan-ketentuan', ['draft' => $this->draft()]);
    }

    /**
     * Record acceptance of the terms (C-09).
     */
    public function syaratStore(Request $request): RedirectResponse
    {
        $request->validate(['setuju_syarat' => ['required', 'accepted']]);

        $this->simpanDraft(['terms_accepted_at' => now()->toDateTimeString()]);

        return redirect()->route('customer.pilihan-layanan');
    }

    /**
     * Display the service choice (C-10).
     */
    public function pilihanLayanan(): View
    {
        return view('customer.pilihan-layanan');
    }

    /**
     * Record the service choice (C-10).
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
     * Display the driver service detail (C-11).
     */
    public function detailLayananSopir(): View|RedirectResponse
    {
        if ($this->draft('self_driver') !== false) {
            return redirect()->route('customer.pilihan-layanan');
        }

        return view('customer.detail-layanan-sopir');
    }

    /**
     * Display the self-drive service detail (C-11).
     */
    public function detailLayananLepasKunci(): View|RedirectResponse
    {
        if ($this->draft('self_driver') !== true) {
            return redirect()->route('customer.pilihan-layanan');
        }

        return view('customer.detail-layanan-lepas-kunci');
    }

    /**
     * Record the service detail and calculated total (C-11).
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
     * Display the personal data form (C-12).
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
     * Store the personal data and private documents in the draft (C-12).
     */
    public function dataDiriStore(DataDiriRequest $request): RedirectResponse
    {
        if (! $this->draft('car_id')) {
            return redirect()->route('customer.katalog');
        }

        $draftCustomer = $this->draft('customer', []);

        foreach (['ktp', 'sim', 'selfie'] as $jenis) {
            $kunci = match ($jenis) {
                'ktp' => 'foto_ktp',
                'sim' => 'foto_sim',
                'selfie' => 'swafoto',
            };

            if (! empty($draftCustomer[$kunci])) {
                Storage::disk('local')->delete($draftCustomer[$kunci]);
            }
        }

        $validated = $request->validated();

        $this->simpanDraft([
            'customer' => [
                'nama_lengkap' => $validated['nama_lengkap'],
                'nomor_hp' => $validated['nomor_hp'],
                'nik' => Crypt::encryptString($validated['nik']),
                'foto_ktp' => $request->file('foto_ktp')->store('verifikasi/ktp', 'local'),
                'foto_sim' => $request->file('foto_sim')->store('verifikasi/sim', 'local'),
                'swafoto' => $request->file('swafoto')->store('verifikasi/selfie', 'local'),
            ],
        ]);

        return redirect()->route('customer.ringkasan-pemesanan');
    }

    /**
     * Stream a verification document from the current booking draft (C-12).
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
     * Display the booking summary (C-13).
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
     * Create the rental atomically from the draft (C-13).
     */
    public function ringkasanStore(Request $request): RedirectResponse
    {
        if (! $this->draftLengkap()) {
            return redirect()->route('customer.katalog');
        }

        $draft = $this->draft();
        $rental = DB::transaction(function () use ($draft, $request): Rental {
            $mobil = Car::whereKey($draft['car_id'])->lockForUpdate()->firstOrFail();
            $start = Carbon::parse($draft['start_date']);
            $end = Carbon::parse($draft['end_date']);

            if (! $this->mobilTersedia($mobil, $start, $end)) {
                abort(409, 'Car tidak tersedia pada tanggal yang dipilih.');
            }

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

            $rental->bookingHistories()->create([
                'sequence_no' => 1,
                'status' => RentalStatus::MenungguPembayaran,
                'changed_by' => $request->user()->account_id,
                'note' => 'Pemesanan dibuat',
                'changed_at' => now(),
            ]);

            return $rental;
        });

        session()->forget(self::DRAFT_KEY);
        session(['pemesanan_terakhir' => $rental->rental_id]);

        return redirect()->route('customer.pilihan-pembayaran');
    }

    /**
     * Display the payment method screen (C-14).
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
     * Display the QRIS payment screen, creating or reusing its payment (C-15).
     */
    public function pembayaranQris(Request $request): View|RedirectResponse
    {
        return $this->tampilkanPembayaran(PaymentMethod::QRIS, $request);
    }

    /**
     * Return the current payment status for the customer's polled screen (C-15/C-16).
     */
    public function statusPembayaran(Request $request): JsonResponse
    {
        $rentalId = $request->integer('id') ?: session('pemesanan_terakhir');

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
            'paid' => in_array($payment->status, [PaymentStatus::MenungguKonfirmasi, PaymentStatus::Berhasil], true),
            'expired' => $kedaluwarsa,
            'expires_at' => $payment->expires_at?->toIso8601String(),
            'redirect_url' => route('customer.beranda'),
        ]);
    }

    /**
     * Display the cash payment screen, creating or reusing its payment (C-16).
     */
    public function pembayaranTunai(Request $request): View|RedirectResponse
    {
        return $this->tampilkanPembayaran(PaymentMethod::Tunai, $request);
    }

    private function tampilkanPembayaran(PaymentMethod $metode, Request $request): View|RedirectResponse
    {
        $rentalId = $request->integer('id') ?: session('pemesanan_terakhir');

        $rental = Rental::query()
            ->with(['payments.qris', 'payments.cash'])
            ->where('account_id', auth()->id())
            ->find($rentalId);

        $statusDiperbolehkan = $metode === PaymentMethod::QRIS
            ? [RentalStatus::MenungguPembayaran, RentalStatus::MenungguVerifikasi]
            : [RentalStatus::MenungguPembayaran];

        if (! $rental || ! in_array($rental->status, $statusDiperbolehkan, true)) {
            return redirect()->route('customer.katalog');
        }

        if ($request->filled('id')) {
            session(['pemesanan_terakhir' => $rental->rental_id]);
        }

        $payment = $rental->payments->first(fn (Payment $item): bool => $item->type === PaymentType::Sewa
            && in_array($item->status, [PaymentStatus::MenungguPembayaran, PaymentStatus::MenungguKonfirmasi], true));

        if ($payment && $payment->method !== $metode) {
            return redirect()->route(
                $payment->method === PaymentMethod::QRIS
                    ? 'customer.pembayaran-qris'
                    : 'customer.pembayaran-tunai'
            );
        }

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

        if ($payment === null && $metode === PaymentMethod::QRIS) {
            try {
                $payment = $this->buatPaymentSewa($rental, $metode);
            } catch (Throwable) {
                return redirect()->route('customer.pilihan-pembayaran')
                    ->with('error', 'Gagal membuat pembayaran QRIS. Silakan coba lagi.');
            }
        }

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

    private function buatPaymentSewa(Rental $rental, PaymentMethod $metode): Payment
    {
        return DB::transaction(function () use ($rental, $metode): Payment {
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

                if (! filled($qrUrl)) {
                    throw new RuntimeException('URL QR Midtrans tidak ditemukan.');
                }

                $payment->qris()->create([
                    'qr_ref' => $qrRef,
                    'qr_code' => $qrUrl,
                    'raw_payload' => $response,
                ]);
            } else {
                $payment->cash()->create(['payment_code' => $this->kodePembayaranTunai()]);
            }

            return $payment;
        });
    }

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
     * @return array<string, mixed>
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
     * @param  array<string, mixed>  $data
     */
    private function simpanDraft(array $data): void
    {
        session([self::DRAFT_KEY => array_replace_recursive($this->draft(), $data)]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resetDraft(array $data): void
    {
        session([self::DRAFT_KEY => $data]);
    }

    private function mobilTersedia(Car $mobil, Carbon $start, Carbon $end): bool
    {
        return Car::query()
            ->whereKey($mobil->car_id)
            ->tersediaUntuk($start, $end)
            ->exists();
    }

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
            'tanggal' => Carbon::parse($this->draft('start_date'))->format('d M Y')
                .' - '.Carbon::parse($this->draft('end_date'))->format('d M Y'),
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
     * @return array<string, mixed>
     */
    private function ringkasanDariRental(Rental $rental): array
    {
        return [
            'foto' => $rental->mobil?->fotoUtama?->path_foto,
            'nama_mobil' => $rental->mobil ? $rental->mobil->merk.' '.$rental->mobil->nama_mobil : '-',
            'harga_mobil' => $this->rupiah($rental->price_per_day),
            'tanggal' => $rental->start_date->format('d M Y').' - '.$rental->end_date->format('d M Y'),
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
     * Jumlah hari kalender inklusif, tanpa pecahan dari waktu end_of_day.
     */
    private function hitungDurasi(Carbon $start, Carbon $end): int
    {
        return (int) $start->copy()->startOfDay()->diffInDays($end->copy()->startOfDay()) + 1;
    }

    private function kodeTransaksi(): string
    {
        do {
            $kode = 'TRX-'.str_pad((string) ((int) Rental::query()->max('rental_id') + 1), 6, '0', STR_PAD_LEFT);
        } while (Rental::where('trx_code', $kode)->exists());

        return $kode;
    }

    /**
     * Unique TNI-XXXX-XXXX code whose eight characters mix letters and digits.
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
