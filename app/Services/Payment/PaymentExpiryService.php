<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Models\Payment;
use App\Models\Rental;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Aturan pembatalan otomatis karena batas waktu pembayaran terlewat.
 *
 * Service ini hanya membatalkan rental yang payment Sewa-nya masih
 * `Menunggu Pembayaran`. Payment `Menunggu Konfirmasi`/`Berhasil` tidak pernah
 * dibatalkan di sini karena uangnya sudah masuk.
 */
final class PaymentExpiryService
{
    /**
     * Batalkan rental bila payment Sewa masih `Menunggu Pembayaran` dan batasnya lewat.
     *
     * @return bool true bila rental benar-benar dibatalkan pada pemanggilan ini.
     */
    public function batalkanJikaKedaluwarsa(Rental $rental, ?CarbonInterface $now = null): bool
    {
        $batasWaktu = $now ?? now();

        return DB::transaction(function () use ($rental, $batasWaktu): bool {
            // Kunci rental agar dua proses (polling + scheduler) tidak membatalkan dua kali.
            $rentalTerkunci = Rental::whereKey($rental->rental_id)
                ->lockForUpdate()
                ->first();

            if ($rentalTerkunci === null) {
                return false;
            }

            // Hanya dua status ini yang masih mungkin dibatalkan otomatis.
            if (! in_array($rentalTerkunci->status, [
                RentalStatus::MenungguPembayaran,
                RentalStatus::MenungguVerifikasi,
            ], true)) {
                return false;
            }

            // Hanya payment Sewa yang masih Menunggu Pembayaran yang dianggap kedaluwarsa.
            $paymentKedaluwarsa = $rentalTerkunci->payments()
                ->where('type', PaymentType::Sewa->value)
                ->where('status', PaymentStatus::MenungguPembayaran->value)
                ->whereNotNull('expires_at')
                ->where('expires_at', '<=', $batasWaktu)
                ->get();

            if ($paymentKedaluwarsa->isEmpty()) {
                return false;
            }

            foreach ($paymentKedaluwarsa as $payment) {
                $payment->update(['status' => PaymentStatus::Kadaluarsa]);
            }

            $rentalTerkunci->update(['cancelled_at' => $batasWaktu]);

            // Dibatalkan lewat transitionTo agar booking_history tetap tercatat.
            $rentalTerkunci->transitionTo(
                RentalStatus::Dibatalkan,
                null,
                'Dibatalkan otomatis: batas pembayaran terlewat'
            );

            return true;
        });
    }

    /**
     * Cek apakah sebuah payment sudah melewati batas waktu pembayarannya.
     */
    public function paymentSudahKedaluwarsa(Payment $payment, ?CarbonInterface $now = null): bool
    {
        return $payment->status === PaymentStatus::MenungguPembayaran
            && $payment->expires_at !== null
            && $payment->expires_at->lessThanOrEqualTo($now ?? now());
    }
}
