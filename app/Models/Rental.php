<?php

namespace App\Models;

use App\Enums\CarStatus;
use App\Enums\RentalStatus;
use Carbon\CarbonInterface;
use Database\Factories\RentalFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * Pesanan sewa milik satu customer untuk satu mobil.
 *
 * Status rental memakai enum RentalStatus dan hanya boleh diubah lewat
 * transitionTo() agar transisi tervalidasi dan booking_history selalu tercatat.
 *
 * @property RentalStatus $status
 */
class Rental extends Model
{
    /** @use HasFactory<RentalFactory> */
    use HasFactory;

    /** @var string */
    protected $table = 'rental';

    /** @var string */
    protected $primaryKey = 'rental_id';

    /** @var list<string> */
    protected $fillable = [
        'trx_code',
        'booking_code',
        'invoice_number',
        'invoice_issued_at',
        'account_id',
        'car_id',
        'start_date',
        'end_date',
        'duration',
        'price_per_day',
        'subtotal',
        'total_rental',
        'late_fee',
        'late_fee_per_hour',
        'self_driver',
        'customer_name',
        'customer_nik',
        'customer_phone',
        'customer_ktp_photo',
        'customer_sim_photo',
        'customer_selfie_photo',
        'terms_accepted_at',
        'status',
        'expires_at',
        'returned_at',
        'cancelled_at',
        'cancel_reason',
    ];

    /** @var list<string> */
    protected $hidden = ['customer_nik'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'start_date' => 'datetime',
            'end_date' => 'datetime',
            'invoice_issued_at' => 'datetime',
            'expires_at' => 'datetime',
            'returned_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'duration' => 'integer',
            'price_per_day' => 'integer',
            'subtotal' => 'integer',
            'total_rental' => 'integer',
            'late_fee' => 'integer',
            'late_fee_per_hour' => 'integer',
            'self_driver' => 'boolean',
            'customer_nik' => 'encrypted',
            'status' => RentalStatus::class,
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function mobil(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function addOn(): HasOne
    {
        return $this->hasOne(AddOn::class, 'rental_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'rental_id');
    }

    public function bookingHistories(): HasMany
    {
        return $this->hasMany(BookingHistory::class, 'rental_id');
    }

    /**
     * Rental yang tanggalnya beririsan dengan rentang inklusif [mulai, selesai].
     *
     * Inklusif artinya satu hari yang sama tetap dianggap bentrok. Contoh:
     * rental 20-22 Desember beririsan dengan permintaan 22-24 Desember.
     */
    #[Scope]
    protected function beririsan(Builder $query, CarbonInterface $mulai, CarbonInterface $selesai): void
    {
        $query->where('start_date', '<=', $selesai)
            ->where('end_date', '>=', $mulai);
    }

    /**
     * Rental yang menahan mobil untuk tanggalnya (aturan 3.1).
     *
     * Menunggu Pembayaran hanya memblokir selama batas waktunya belum lewat,
     * supaya pesanan yang ditinggalkan customer tidak menahan mobil selamanya.
     */
    #[Scope]
    protected function pemblokir(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->whereIn('status', [
                RentalStatus::MenungguVerifikasi->value,
                RentalStatus::PembayaranBerhasil->value,
                RentalStatus::Berjalan->value,
                RentalStatus::Terlambat->value,
            ])->orWhere(function (Builder $query): void {
                $query->where('status', RentalStatus::MenungguPembayaran->value)
                    ->where('expires_at', '>', now());
            });
        });
    }

    /**
     * Satu-satunya jalur sah untuk mengubah status rental.
     *
     * Method ini memvalidasi transisi, mengunci baris rental, menulis satu baris
     * booking_history, dan menyesuaikan status mobil untuk transisi Berjalan/Selesai.
     */
    public function transitionTo(RentalStatus $status, ?Account $changedBy = null, ?string $note = null): void
    {
        // Daftar transisi yang diizinkan. Status Selesai/Dibatalkan bersifat final.
        $allowed = match ($this->status) {
            RentalStatus::MenungguPembayaran => [RentalStatus::MenungguVerifikasi, RentalStatus::PembayaranBerhasil, RentalStatus::Dibatalkan],
            RentalStatus::MenungguVerifikasi => [RentalStatus::PembayaranBerhasil, RentalStatus::Dibatalkan],
            RentalStatus::PembayaranBerhasil => [RentalStatus::Berjalan, RentalStatus::Dibatalkan],
            RentalStatus::Berjalan => [RentalStatus::Terlambat, RentalStatus::Selesai],
            RentalStatus::Terlambat => [RentalStatus::Selesai],
            RentalStatus::Selesai,
            RentalStatus::Dibatalkan => [],
        };

        if (! in_array($status, $allowed, true)) {
            throw new \InvalidArgumentException(
                "Transisi status {$this->status->value} ke {$status->value} tidak diizinkan."
            );
        }

        DB::transaction(function () use ($status, $changedBy, $note): void {
            $rental = self::whereKey($this->rental_id)->lockForUpdate()->firstOrFail();

            // sequence_no harus unik per rental dan terus bertambah sebagai urutan audit.
            $sequenceNo = (int) $rental->bookingHistories()->max('sequence_no') + 1;

            $rental->status = $status;
            $rental->save();

            $rental->bookingHistories()->create([
                'sequence_no' => $sequenceNo,
                'status' => $status,
                'changed_by' => $changedBy?->account_id,
                'note' => $note,
                'changed_at' => now(),
            ]);

            // Sisi efek status mobil: hanya Berjalan/Selesai yang mengubah status mobil.
            if ($status === RentalStatus::Berjalan) {
                Car::whereKey($rental->car_id)->update(['status' => CarStatus::Disewa->value]);
            }

            if ($status === RentalStatus::Selesai) {
                // Jangan menimpa Perbaikan/Nonaktif yang mungkin diubah admin saat sewa berlangsung.
                Car::whereKey($rental->car_id)
                    ->where('status', CarStatus::Disewa->value)
                    ->update(['status' => CarStatus::Tersedia->value]);
            }

            // Sinkronkan objek di memori agar pemanggil langsung melihat status baru.
            $this->status = $status;
        });
    }
}
