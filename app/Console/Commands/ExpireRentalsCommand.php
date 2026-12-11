<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Models\Rental;
use App\Services\Payment\PaymentExpiryService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

#[Signature('rentals:expire')]
#[Description('Membatalkan rental yang batas pembayarannya sudah terlewat.')]
/**
 * Membatalkan rental yang batas pembayarannya sudah lewat.
 *
 * Query hanya mengambil rental dengan payment Sewa berstatus Menunggu Pembayaran,
 * jadi payment yang sudah Menunggu Konfirmasi/Berhasil tidak pernah dibatalkan.
 */
class ExpireRentalsCommand extends Command
{
    /**
     * Menjalankan command.
     */
    public function handle(PaymentExpiryService $paymentExpiry): int
    {
        $now = now();
        $dibatalkan = 0;

        Rental::query()
            ->whereIn('status', [
                RentalStatus::MenungguPembayaran->value,
                RentalStatus::MenungguVerifikasi->value,
            ])
            ->whereHas('payments', function (Builder $query) use ($now): void {
                $query->where('type', PaymentType::Sewa->value)
                    ->where('status', PaymentStatus::MenungguPembayaran->value)
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', $now);
            })
            // chunkById menjaga memori tetap kecil bila rental sudah banyak.
            ->chunkById(100, function (Collection $rentals) use ($paymentExpiry, $now, &$dibatalkan): void {
                foreach ($rentals as $rental) {
                    // Service melakukan lock + validasi ulang sebelum membatalkan.
                    if ($paymentExpiry->batalkanJikaKedaluwarsa($rental, $now)) {
                        $dibatalkan++;
                    }
                }
            });

        $this->info("{$dibatalkan} rental dibatalkan otomatis.");

        return self::SUCCESS;
    }
}
