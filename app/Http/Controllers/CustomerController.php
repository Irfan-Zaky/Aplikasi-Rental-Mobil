<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Http\Requests\CustomerProfileUpdateRequest;
use App\Models\Rental;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Beranda customer: ringkasan jumlah pesanan dan pesanan terakhir.
 */
class CustomerController extends Controller
{
    /**
     * Menampilkan dashboard customer.
     */
    public function beranda(Request $request): View
    {
        $user = $request->user();

        // Hitungan dipisah per kelompok status agar kartu ringkasan mudah dibaca.
        $jumlahAktif = $user->rentals()
            ->whereIn('status', [RentalStatus::PembayaranBerhasil, RentalStatus::Berjalan, RentalStatus::Terlambat])
            ->count();

        $jumlahMenunggu = $user->rentals()
            ->whereIn('status', [RentalStatus::MenungguPembayaran, RentalStatus::MenungguVerifikasi])
            ->count();

        $jumlahSelesai = $user->rentals()
            ->where('status', RentalStatus::Selesai)
            ->count();

        $rentalTerakhir = $user->rentals()
            ->with('mobil')
            ->latest()
            ->first();

        $pesananTerakhir = $rentalTerakhir ? (object) [
            'id' => $rentalTerakhir->rental_id,
            'nama_mobil' => $rentalTerakhir->mobil
                ? ($rentalTerakhir->mobil->merk.' '.$rentalTerakhir->mobil->nama_mobil)
                : 'Car',
            'tgl_sewa' => $rentalTerakhir->start_date->format('d M Y H:i').' - '.$rentalTerakhir->end_date->format('d M Y H:i'),
            'total_biaya' => 'Rp '.number_format($rentalTerakhir->total_rental + ($rentalTerakhir->late_fee ?? 0), 0, ',', '.'),
            'status' => $rentalTerakhir->status->value,
        ] : null;

        return view('customer.beranda', [
            'namaCustomer' => $user->name,
            'fotoProfil' => $user->photo_profil,
            'jumlahAktif' => $jumlahAktif,
            'jumlahMenunggu' => $jumlahMenunggu,
            'jumlahSelesai' => $jumlahSelesai,
            'pesananTerakhir' => $pesananTerakhir,
        ]);
    }

    /**
     * Menampilkan riwayat rental milik customer yang login.
     *
     * Customer hanya melihat rental dengan account_id miliknya.
     */
    public function riwayat(Request $request): View
    {
        $tab = $request->query('tab', 'semua');

        $query = $request->user()
            ->rentals()
            ->with(['mobil.fotoUtama', 'payments'])
            ->latest();

        // Filter tab: Semua, Aktif, Selesai
        if ($tab === 'aktif') {
            $query->whereIn('status', [RentalStatus::PembayaranBerhasil, RentalStatus::Berjalan, RentalStatus::Terlambat]);
        } elseif ($tab === 'selesai') {
            $query->where('status', RentalStatus::Selesai);
        }

        // Pencarian jika ada
        if ($keyword = $request->query('keyword')) {
            $query->where(function ($q) use ($keyword): void {
                $q->where('trx_code', 'like', "%{$keyword}%")
                    ->orWhere('booking_code', 'like', "%{$keyword}%")
                    ->orWhereHas('mobil', function ($m) use ($keyword): void {
                        $m->where('nama_mobil', 'like', "%{$keyword}%")
                            ->orWhere('merk', 'like', "%{$keyword}%");
                    });
            });
        }

        $rentals = $query->get();

        $riwayat = $rentals->map(function (Rental $rental) {
            $total = $rental->total_rental + ($rental->late_fee ?? 0);
            $fotoPath = $rental->mobil?->fotoUtama?->path_foto;

            return (object) [
                'id' => $rental->rental_id,
                'kode' => $rental->booking_code ?? $rental->trx_code,
                'nama_mobil' => $rental->mobil ? ($rental->mobil->merk.' '.$rental->mobil->nama_mobil) : 'Car',
                'foto_mobil' => $fotoPath ? asset('storage/'.$fotoPath) : asset('img/foto-mobil-kecil.png'),
                'tgl_sewa' => $rental->start_date->format('d M Y H:i').' - '.$rental->end_date->format('d M Y H:i'),
                'total_biaya' => 'Rp '.number_format($total, 0, ',', '.'),
                'status' => $rental->status->value,
            ];
        });

        return view('customer.riwayat', [
            'riwayat' => $riwayat,
            'tab' => $tab,
        ]);
    }

    /**
     * Menampilkan detail satu pesanan milik customer.
     *
     * Kode booking dan invoice sengaja menampilkan "Menunggu konfirmasi
     * pembayaran" selama admin belum mengonfirmasi pembayaran.
     */
    public function detailPesanan(Request $request): View
    {
        $id = $request->query('id');

        $rental = $request->user()
            ->rentals()
            ->with(['mobil.fotoUtama', 'addOn', 'payments.qris', 'payments.cash'])
            ->findOrFail($id);

        // Tahap visual: 1 = menunggu pembayaran/verifikasi, 2 = aktif, 3 = selesai.
        $tahap = match ($rental->status) {
            RentalStatus::MenungguPembayaran,
            RentalStatus::MenungguVerifikasi => 1,
            RentalStatus::PembayaranBerhasil,
            RentalStatus::Berjalan,
            RentalStatus::Terlambat => 2,
            RentalStatus::Selesai => 3,
            RentalStatus::Dibatalkan => 1,
        };

        $lateFee = $rental->late_fee ?? 0;
        $driverFee = (int) ($rental->addOn?->driver_fee ?? 0);
        $total = $rental->total_rental + $lateFee;
        $paymentSewa = $rental->payments->firstWhere('type', PaymentType::Sewa);

        $dibatalkan = $rental->status === RentalStatus::Dibatalkan;

        // Pesanan yang dibatalkan tidak lagi menunggu konfirmasi admin. Bila kode
        // booking/invoice sempat terbit sebelum pembatalan, tetap ditampilkan.
        $kodeBooking = filled($rental->booking_code)
            ? $rental->booking_code
            : ($dibatalkan ? '-' : 'Menunggu konfirmasi pembayaran');
        $invoice = filled($rental->invoice_number)
            ? $rental->invoice_number
            : ($dibatalkan ? '-' : 'Menunggu konfirmasi pembayaran');

        $tautanPembayaran = match ($paymentSewa?->method) {
            PaymentMethod::QRIS => $paymentSewa?->qris?->qr_code
                && in_array($rental->status, [RentalStatus::MenungguPembayaran, RentalStatus::MenungguVerifikasi], true)
                ? route('customer.pembayaran-qris', ['id' => $rental->rental_id])
                : null,
            PaymentMethod::Tunai => $paymentSewa?->cash?->payment_code
                && $rental->status === RentalStatus::MenungguPembayaran
                ? route('customer.pembayaran-tunai', ['id' => $rental->rental_id])
                : null,
            default => null,
        };

        $tautanInvoice = filled($rental->invoice_number)
            ? route('customer.invoice', ['id' => $rental->rental_id])
            : null;

        $kontakSopir = config('rental.contact_phone');

        $durasiKeterlambatan = null;
        $waktuKembali = $rental->returned_at
            ?? ($rental->status === RentalStatus::Terlambat ? now() : null);

        if ($waktuKembali && $waktuKembali->gt($rental->end_date)) {
            $menit = $rental->end_date->diffInMinutes($waktuKembali);
            $jam = (int) max(1, ceil($menit / 60));
            $durasiKeterlambatan = "{$jam} jam";
        }

        $pesanan = (object) [
            'id' => $rental->rental_id,
            'tahap' => $tahap,
            'kode' => $kodeBooking,
            'kode_booking' => $kodeBooking,
            'invoice' => $invoice,
            'invoice_url' => $tautanInvoice,
            'nama_mobil' => $rental->mobil ? ($rental->mobil->merk.' '.$rental->mobil->nama_mobil) : '-',
            'tgl_sewa' => $rental->start_date->format('d M Y H:i').' - '.$rental->end_date->format('d M Y H:i'),
            'layanan' => $rental->self_driver ? 'Lepas Kunci' : 'Dengan Sopir',
            'penerimaan' => $rental->addOn?->handover_method?->value === 'Diantar'
                ? 'Diantar ('.($rental->addOn->pickup_point ?? '-').')'
                : 'Ambil di garasi',
            'nama_customer' => $rental->customer_name,
            'nomor_hp' => $rental->customer_phone,
            'subtotal' => $this->rupiah($rental->subtotal),
            'biaya_sopir' => $driverFee > 0 ? $this->rupiah($driverFee) : null,
            'denda' => $lateFee > 0 ? $this->rupiah($lateFee) : null,
            'denda_perjam' => $lateFee > 0 ? $this->rupiah($rental->late_fee_per_hour) : null,
            'durasi_keterlambatan' => $lateFee > 0 ? $durasiKeterlambatan : null,
            'total_biaya' => $this->rupiah($total),
            'status' => $rental->status->value,
            'metode' => $paymentSewa?->method?->value ?? '-',
            'status_pembayaran' => $paymentSewa?->status?->value ?? '-',
            'tautan_pembayaran' => $tautanPembayaran,
            'dibatalkan' => $dibatalkan,
            'cancel_reason' => $rental->cancel_reason,
            'cancelled_at' => $rental->cancelled_at?->timezone('Asia/Jakarta')->translatedFormat('d M Y · H.i'),
            'kontak_sopir' => $kontakSopir,
        ];

        return view('customer.detail-pesanan', [
            'pesanan' => $pesanan,
            'rental' => $rental,
        ]);
    }

    /**
     * Menampilkan invoice untuk rental milik customer.
     *
     * Invoice hanya tersedia setelah admin mengonfirmasi pembayaran (F006),
     * yaitu saat nomor invoice sudah terbit pada rental.
     */
    public function invoice(Request $request): View
    {
        $id = $request->query('id');

        $rental = $request->user()
            ->rentals()
            ->with(['mobil', 'addOn', 'payments'])
            ->findOrFail($id);

        abort_unless(filled($rental->invoice_number), 404);

        $paymentSewa = $rental->payments->firstWhere('type', PaymentType::Sewa);
        $driverFee = (int) ($rental->addOn?->driver_fee ?? 0);
        $lateFee = $rental->late_fee ?? 0;
        $kontakSopir = config('rental.contact_phone');

        return view('customer.invoice', [
            'invoice' => [
                'status' => 'Lunas',
                'total' => $this->rupiah($rental->total_rental + $lateFee),
                'nomor_invoice' => $rental->invoice_number,
                'metode' => $paymentSewa?->method?->value ?? '-',
                'kode_booking' => $rental->booking_code ?? '-',
                'nama_customer' => $rental->customer_name,
                'nama_mobil' => $rental->mobil ? ($rental->mobil->merk.' '.$rental->mobil->nama_mobil) : '-',
                'tanggal_sewa' => $rental->start_date->format('d M Y H:i').' - '.$rental->end_date->format('d M Y H:i'),
                'layanan' => $rental->self_driver ? 'Lepas Kunci' : 'Dengan Sopir',
                'durasi' => $rental->duration,
                'harga_per_hari' => $this->rupiah($rental->price_per_day),
                'subtotal' => $this->rupiah($rental->subtotal),
                'biaya_tambahan_label' => 'Biaya sopir',
                'biaya_tambahan' => $driverFee > 0 ? $this->rupiah($driverFee) : null,
                'denda' => $lateFee > 0 ? $this->rupiah($lateFee) : null,
                'kontak_sopir' => $kontakSopir,
                'kembali_url' => route('customer.detail-pesanan', ['id' => $rental->rental_id]),
            ],
        ]);
    }

    /**
     * Display the customer's profile.
     */
    public function profil(Request $request): View
    {
        $user = $request->user();

        return view('customer.profil', [
            'namaCustomer' => $user->name,
            'usernameCustomer' => $user->username,
            'emailCustomer' => $user->email,
            'nomorHpCustomer' => $user->no_hp,
            'fotoProfil' => $user->photo_profil,
        ]);
    }

    /**
     * Display the customer profile edit form.
     */
    public function editProfil(Request $request): View
    {
        $user = $request->user();

        return view('customer.edit-profil', [
            'namaCustomer' => $user->name,
            'usernameCustomer' => $user->username,
            'emailCustomer' => $user->email,
            'nomorHpCustomer' => $user->no_hp,
            'fotoProfil' => $user->photo_profil,
        ]);
    }

    /**
     * Update the customer's profile information.
     */
    public function updateProfil(CustomerProfileUpdateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $user->fill([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'no_hp' => $data['no_hp'],
        ]);

        if (filled($data['password'] ?? null)) {
            $user->password = $data['password'];
        }

        if ($request->boolean('hapus_foto_profil')) {
            if ($user->photo_profil) {
                Storage::disk('public')->delete($user->photo_profil);
            }

            $user->photo_profil = null;
        } elseif ($request->hasFile('photo_profil')) {
            if ($user->photo_profil) {
                Storage::disk('public')->delete($user->photo_profil);
            }

            $user->photo_profil = $request->file('photo_profil')->store('profil', 'public');
        }

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        return redirect()->route('customer.profil')->with('status', 'profil-updated');
    }

    private function rupiah(int $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
