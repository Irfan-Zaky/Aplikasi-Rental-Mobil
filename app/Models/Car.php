<?php

namespace App\Models;

use App\Enums\CarStatus;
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
