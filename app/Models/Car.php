<?php

namespace App\Models;

use App\Enums\CarStatus;
use Carbon\CarbonInterface;
use Database\Factories\CarFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Car extends Model
{
    /** @use HasFactory<CarFactory> */
    use HasFactory, SoftDeletes;

    /** @var string */
    protected $table = 'car';

    /** @var string */
    protected $primaryKey = 'car_id';

    /** @var list<string> */
    protected $fillable = [
        'kode_mobil',
        'merk',
        'nama_mobil',
        'jenis',
        'status',
        'nonaktif_at',
        'harga_sewa',
        'nomor_polisi',
        'spesifikasi',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'nonaktif_at' => 'datetime',
            'harga_sewa' => 'integer',
        ];
    }

    #[Scope]
    protected function tampilDiKatalog(Builder $query): void
    {
        $query->where('status', '!=', CarStatus::Nonaktif->value)
            ->where(function (Builder $query): void {
                $query->whereNull('nonaktif_at')
                    ->orWhere('nonaktif_at', '>', now());
            });
    }

    /**
     * Mobil yang dapat dipesan untuk rentang tanggal tertentu (aturan 3.1).
     */
    #[Scope]
    protected function tersediaUntuk(Builder $query, CarbonInterface $mulai, CarbonInterface $selesai): void
    {
        $query->whereNotIn('status', [CarStatus::Perbaikan->value, CarStatus::Nonaktif->value])
            ->where(function (Builder $query) use ($selesai): void {
                $query->whereNull('nonaktif_at')
                    ->orWhere('nonaktif_at', '>', $selesai);
            })
            ->whereDoesntHave('rentals', function (Builder $query) use ($mulai, $selesai): void {
                $query->beririsan($mulai, $selesai)->pemblokir();
            });
    }

    /**
     * Cek ketersediaan satu mobil untuk rentang tanggal (aturan 3.1).
     */
    public function tersediaUntukRentang(CarbonInterface $mulai, CarbonInterface $selesai): bool
    {
        return static::query()
            ->whereKey($this->getKey())
            ->tersediaUntuk($mulai, $selesai)
            ->exists();
    }

    public function rentals(): HasMany
    {
        return $this->hasMany(Rental::class, 'car_id');
    }

    public function fotos(): HasMany
    {
        return $this->hasMany(CarPhoto::class, 'car_id');
    }

    public function fotoUtama(): HasOne
    {
        return $this->hasOne(CarPhoto::class, 'car_id')
            ->where('is_utama', true)
            ->orderByDesc('photo_id');
    }
}
