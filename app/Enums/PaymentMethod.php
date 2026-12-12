<?php

namespace App\Enums;

/**
 * Metode pembayaran utama: QRIS lewat Midtrans atau Tunai di garasi.
 */
enum PaymentMethod: string
{
    case QRIS = 'QRIS';
    case Tunai = 'Tunai';
}
