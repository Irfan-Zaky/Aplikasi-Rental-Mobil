<?php

declare(strict_types=1);

namespace App\Services\Car;

use App\Enums\RentalStatus;
use App\Models\Car;
use App\Models\Rental;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

final class CarDeactivationService
{
    /**
     * Tanggal mulai berlaku Nonaktif: tanggal pilihan admin atau hari setelah
     * rental pemblokir terakhir berakhir, mana yang lebih akhir.
     */
    public function tanggalEfektif(Car $mobil, Carbon $tanggalDiminta): Carbon
    {
        $tanggalEfektif = $tanggalDiminta->copy()->startOfDay();
        $akhirRental = Rental::query()
            ->where('car_id', $mobil->car_id)
            ->where(function (Builder $query): void {
                $query->whereIn('status', [
                    RentalStatus::MenungguVerifikasi->value,
                    RentalStatus::PembayaranBerhasil->value,
                    RentalStatus::Berjalan->value,
                    RentalStatus::Terlambat->value,
                ])->orWhere(function (Builder $query): void {
                    $query->where('status', RentalStatus::MenungguPembayaran->value)
                        ->where('expires_at', '>', now());
                });
            })
            ->max('end_date');

        if ($akhirRental === null) {
            return $tanggalEfektif;
        }

        $tanggalSelesaiRental = Carbon::parse($akhirRental)->addDay()->startOfDay();

        return $tanggalSelesaiRental->greaterThan($tanggalEfektif)
            ? $tanggalSelesaiRental
            : $tanggalEfektif;
    }
}
