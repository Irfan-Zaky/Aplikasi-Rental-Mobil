<?php

namespace App\Enums;

/**
 * Status pembayaran (kolom payment.status).
 *
 * Menunggu Konfirmasi hanya dipakai QRIS setelah settlement dari Midtrans.
 * Tunai langsung berubah menjadi Berhasil saat admin mengonfirmasi.
 */
enum PaymentStatus: string
{
    case MenungguPembayaran = 'Menunggu Pembayaran';
    case MenungguKonfirmasi = 'Menunggu Konfirmasi';
    case Berhasil = 'Berhasil';
    case Gagal = 'Gagal';
    case Kadaluarsa = 'Kadaluarsa';
}
