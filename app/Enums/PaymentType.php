<?php

namespace App\Enums;

/**
 * Jenis payment: Sewa (biaya rental) atau Denda (keterlambatan pengembalian).
 */
enum PaymentType: string
{
    case Sewa = 'Sewa';
    case Denda = 'Denda';
}
