<?php

return [
    // Tarif biaya sopir per hari dan batas waktu pembayaran.
    // Semua nilai bisa diubah lewat .env tanpa mengubah kode.
    'driver_fee_per_day' => (int) env('RENTAL_DRIVER_FEE_PER_DAY', 75000),
    'contact_phone' => env('RENTAL_CONTACT_PHONE', '081234567890'),
    'pending_ttl_minutes' => (int) env('RENTAL_PENDING_TTL_MINUTES', 30),
    'qris_ttl_minutes' => (int) env('RENTAL_QRIS_TTL_MINUTES', 10),
    'cash_ttl_hours' => (int) env('RENTAL_CASH_TTL_HOURS', 3),
    'cash_ttl_minutes' => env('RENTAL_CASH_TTL_MINUTES'),
    'late_fee_rate_per_hour' => (float) env('RENTAL_LATE_FEE_RATE_PER_HOUR', 0.06),
];
