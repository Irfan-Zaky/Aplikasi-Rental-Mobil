<?php

namespace App\Enums;

/**
 * Status operasional mobil (kolom car.status).
 *
 * Disewa dikelola otomatis oleh Rental::transitionTo(), bukan input manual admin.
 */
enum CarStatus: string
{
    case Tersedia = 'Tersedia';
    case Disewa = 'Disewa';
    case Perbaikan = 'Perbaikan';
    case Nonaktif = 'Nonaktif';

    /**
     * Status yang boleh dipilih admin lewat form tambah/edit mobil.
     * `Disewa` dikelola sistem lewat rental `Berjalan`, bukan input manual.
     *
     * @return list<self>
     */
    public static function editable(?self $statusSaatIni = null): array
    {
        $pilihan = [self::Tersedia, self::Perbaikan, self::Nonaktif];

        if ($statusSaatIni === self::Disewa) {
            $pilihan[] = self::Disewa;
        }

        return $pilihan;
    }

    /**
     * @return list<string>
     */
    public static function editableValues(?self $statusSaatIni = null): array
    {
        return array_map(
            static fn (self $status): string => $status->value,
            self::editable($statusSaatIni),
        );
    }
}
