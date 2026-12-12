<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use Database\Factories\PaymentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pembayaran milik satu rental. Satu rental bisa punya beberapa payment:
 * - type Sewa: pembayaran utama (QRIS atau Tunai).
 * - type Denda: pembayaran denda keterlambatan.
 *
 * Detail metode disimpan di tabel qris atau cash (relasi satu-ke-satu).
 *
 * @property PaymentStatus $status
 * @property PaymentMethod $method
 * @property PaymentType $type
 */
class Payment extends Model
{
    /** @use HasFactory<PaymentFactory> */
    use HasFactory;

    /** @var string */
    protected $table = 'payment';

    /** @var string */
    protected $primaryKey = 'payment_id';

    /** @var list<string> */
    protected $fillable = [
        'rental_id',
        'type',
        'method',
        'amount',
        'status',
        'expires_at',
        'paid_at',
        'confirmed_by',
        'confirmed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'status' => PaymentStatus::class,
            'method' => PaymentMethod::class,
            'type' => PaymentType::class,
        ];
    }

    public function rental(): BelongsTo
    {
        return $this->belongsTo(Rental::class, 'rental_id');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'confirmed_by');
    }

    public function qris(): HasOne
    {
        return $this->hasOne(Qris::class, 'payment_id');
    }

    public function cash(): HasOne
    {
        return $this->hasOne(Cash::class, 'payment_id');
    }
}
