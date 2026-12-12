<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Qris;
use App\Services\Midtrans\MidtransClient;
use App\Services\Payment\PaymentStatusUpdater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * Menerima notifikasi pembayaran QRIS dari Midtrans.
 *
 * Alur: validasi payload -> verifikasi signature -> cari qris -> Get Status
 * Midtrans -> serahkan perubahan status ke PaymentStatusUpdater.
 */
final class QrisWebhookController extends Controller
{
    public function __invoke(
        Request $request,
        MidtransClient $midtrans,
        PaymentStatusUpdater $updater,
    ): JsonResponse {
        // Field ini wajib ada; transaction_status dari notifikasi hanya informasi awal.
        $payload = $request->validate([
            'order_id' => ['required', 'string', 'max:100'],
            'status_code' => ['required', 'string'],
            'gross_amount' => ['required', 'string'],
            'signature_key' => ['required', 'string'],
            'transaction_status' => ['sometimes', 'string'],
        ]);

        // Signature = SHA512(order_id + status_code + gross_amount + Signature Secret Key).
        $expected = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].(string) config('midtrans.signature_secret_key'),
        );

        // hash_equals mencegah timing attack saat membandingkan signature.
        if (! hash_equals($expected, $payload['signature_key'])) {
            return response()->json(['message' => 'Signature tidak valid.'], 403);
        }

        // qr_ref adalah order_id yang kita kirim ke Midtrans saat charge.
        $qris = Qris::where('qr_ref', $payload['order_id'])->firstOrFail();

        try {
            // Jangan percaya transaction_status dari body; ambil status resmi dari API.
            $statusPayload = $midtrans->status($qris->qr_ref);
        } catch (Throwable) {
            logger()->error('Gagal mengambil status Midtrans untuk webhook QRIS', [
                'order_id' => $qris->qr_ref,
            ]);

            // 502 memberi tahu Midtrans bahwa kita gagal memproses dan perlu retry.
            return response()->json(['message' => 'Gagal memverifikasi status pembayaran.'], 502);
        }

        // Midtrans mengembalikan 407 untuk transaksi expire yang tetap valid di Get Status.
        if (! in_array((string) ($statusPayload['status_code'] ?? ''), ['200', '201', '407'], true)
            || ! filled($statusPayload['transaction_status'] ?? null)) {
            logger()->error('Status Midtrans tidak valid untuk webhook QRIS', [
                'order_id' => $qris->qr_ref,
                'status_code' => $statusPayload['status_code'] ?? null,
            ]);

            return response()->json(['message' => 'Gagal memverifikasi status pembayaran.'], 502);
        }

        $updater->applyMidtrans($qris->qr_ref, $statusPayload);

        // Balas 200 agar Midtrans tidak mengirim notifikasi yang sama berulang.
        return response()->json(['status' => 'ok']);
    }
}
