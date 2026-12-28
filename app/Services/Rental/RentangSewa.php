<?php

declare(strict_types=1);

namespace App\Services\Rental;

use Carbon\Carbon;
use InvalidArgumentException;

/**
 * Menghitung rentang waktu sewa dari input tanggal dan jam customer.
 *
 * - duration = jumlah hari kalender inklusif (selisih tanggal + 1).
 * - start    = tanggal mulai + jam mulai (datetime penuh).
 * - end      = start + (24 jam x duration).
 */
final class RentangSewa
{
    /**
     * Menghitung start, end, dan duration dari input customer.
     *
     * @return array{start: Carbon, end: Carbon, duration: int}
     *
     * @throws InvalidArgumentException Bila tanggal selesai sebelum tanggal mulai.
     */
    public function hitung(string $tanggalMulai, string $jamMulai, string $tanggalSelesai): array
    {
        $mulai = Carbon::createFromFormat('!Y-m-d', $tanggalMulai);
        $selesai = Carbon::createFromFormat('!Y-m-d', $tanggalSelesai);

        if ($selesai->lessThan($mulai)) {
            throw new InvalidArgumentException('Tanggal selesai tidak boleh sebelum tanggal mulai.');
        }

        $duration = (int) $mulai->diffInDays($selesai) + 1;

        $start = Carbon::createFromFormat('!Y-m-d H:i', $tanggalMulai.' '.$jamMulai);
        $end = $start->copy()->addHours(24 * $duration);

        return [
            'start' => $start,
            'end' => $end,
            'duration' => $duration,
        ];
    }
}
