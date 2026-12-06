<?php

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Models\Payment;
use App\Models\Rental;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class PaymentExpiryService
{
    /**
     * Batalkan rental bila payment Sewa masih `Menunggu Pembayaran` dan batasnya lewat.
     */
    public function batalkanJikaKedaluwarsa(Rental $rental, ?CarbonInterface $now = null): bool
    {
        $batasWaktu = $now ?? now();

        return DB::transaction(function () use ($rental, $batasWaktu): bool {
            $rentalTerkunci = Rental::whereKey($rental->rental_id)
                ->lockForUpdate()
                ->first();

            if ($rentalTerkunci === null) {
                return false;
            }

            if (! in_array($rentalTerkunci->status, [
                RentalStatus::MenungguPembayaran,
                RentalStatus::MenungguVerifikasi,
            ], true)) {
                return false;
            }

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

            $rentalTerkunci->transitionTo(
                RentalStatus::Dibatalkan,
                null,
                'Dibatalkan otomatis: batas pembayaran terlewat'
            );

            return true;
        });
    }

    /**
     * Payment sewa yang masih menunggu pembayaran dan sudah melewati batas waktunya.
     */
    public function paymentSudahKedaluwarsa(Payment $payment, ?CarbonInterface $now = null): bool
    {
        return $payment->status === PaymentStatus::MenungguPembayaran
            && $payment->expires_at !== null
            && $payment->expires_at->lessThanOrEqualTo($now ?? now());
    }
}
