<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Enums\PaymentStatus;
use App\Enums\RentalStatus;
use App\Models\Payment;
use App\Models\Qris;
use App\Models\Rental;
use Illuminate\Support\Facades\DB;

/**
 * Menerapkan status dari Midtrans ke payment + rental.
 *
 * Aturan penting:
 * - Hanya payment berstatus Menunggu Pembayaran yang diproses, sehingga webhook
 *   duplikat tidak menulis booking_history ganda (idempoten).
 * - `settlement` TIDAK membuat payment Berhasil. Statusnya menjadi Menunggu
 *   Konfirmasi dan rental Menunggu Verifikasi; admin masih harus mengonfirmasi.
 */
final class PaymentStatusUpdater
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function applyMidtrans(string $orderId, array $payload): Payment
    {
        // qr_ref adalah kunci idempotensi: satu order Midtrans = satu baris qris.
        $qris = Qris::where('qr_ref', $orderId)->firstOrFail();

        return DB::transaction(function () use ($qris, $payload): Payment {
            $paymentAwal = Payment::findOrFail($qris->payment_id);

            // Kunci rental lebih dulu, baru payment, agar urutan lock konsisten.
            $rental = Rental::whereKey($paymentAwal->rental_id)->lockForUpdate()->firstOrFail();
            $payment = Payment::whereKey($paymentAwal->payment_id)->lockForUpdate()->firstOrFail();

            $status = (string) ($payload['transaction_status'] ?? '');

            // Payment yang sudah final tidak diproses lagi.
            if ($payment->status !== PaymentStatus::MenungguPembayaran) {
                if ($status === 'settlement' && in_array($payment->status, [PaymentStatus::Gagal, PaymentStatus::Kadaluarsa], true)) {
                    logger()->critical('Settlement diterima untuk payment yang sudah ditutup', [
                        'payment_id' => $payment->payment_id,
                        'order_id' => $qris->qr_ref,
                    ]);
                }

                return $payment;
            }

            // Pemetaan status Midtrans ke status internal.
            match ($status) {
                'settlement' => $this->tandaiMenungguKonfirmasi($payment, $rental),
                'deny', 'failure' => $payment->update(['status' => PaymentStatus::Gagal]),
                'expire', 'cancel' => $this->kedaluwarsa($payment, $rental),
                default => null,
            };

            // Simpan payload terbaru untuk audit dan debugging.
            $qris->update(['raw_payload' => $payload]);

            return $payment->refresh();
        });
    }

    /**
     * Settlement = uang diterima gateway, tetapi belum final secara bisnis.
     */
    private function tandaiMenungguKonfirmasi(Payment $payment, Rental $rental): void
    {
        $payment->update(['status' => PaymentStatus::MenungguKonfirmasi]);

        // Hanya naikkan rental bila masih Menunggu Pembayaran; jangan menurunkan status lain.
        if ($rental->status === RentalStatus::MenungguPembayaran) {
            $rental->transitionTo(RentalStatus::MenungguVerifikasi, null, 'Webhook QRIS diterima');
        }
    }

    /**
     * QRIS expire/cancel membatalkan rental bila belum berjalan.
     */
    private function kedaluwarsa(Payment $payment, Rental $rental): void
    {
        $payment->update(['status' => PaymentStatus::Kadaluarsa]);

        if (in_array($rental->status, [RentalStatus::MenungguPembayaran, RentalStatus::MenungguVerifikasi], true)) {
            $rental->update(['cancelled_at' => now()]);
            $rental->transitionTo(RentalStatus::Dibatalkan, null, 'QRIS kedaluwarsa');
        }
    }
}
