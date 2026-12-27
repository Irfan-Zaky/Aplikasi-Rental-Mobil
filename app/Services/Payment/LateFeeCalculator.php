<?php

declare(strict_types=1);

namespace App\Services\Payment;

use Carbon\Carbon;

/**
 * Menghitung denda keterlambatan: jumlah jam terlambat x tarif denda per jam.
 *
 * Keterlambatan dibulatkan ke atas per jam dan minimal satu jam.
 * Tarif per jam diambil dari snapshot rental.late_fee_per_hour.
 */
final class LateFeeCalculator
{
    public function hitung(Carbon $endDate, int $tarifPerJam, ?Carbon $now = null): int
    {
        $now ??= now();

        // Belum lewat end_date atau tarif tidak positif berarti tidak ada denda.
        if ($now->lessThanOrEqualTo($endDate) || $tarifPerJam <= 0) {
            return 0;
        }

        $menit = (int) ceil($endDate->diffInMinutes($now));
        $jam = max(1, (int) ceil($menit / 60));

        return $jam * $tarifPerJam;
    }
}
