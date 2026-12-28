<?php

use App\Enums\CarStatus;
use App\Enums\RentalStatus;
use App\Models\BookingHistory;
use App\Models\Car;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('memulai sewa yang sudah tiba dan menandai yang terlambat', function (): void {
    $this->travelTo('2026-11-24 10:00:00');

    $mobilSewa = Car::factory()->create(['status' => CarStatus::Tersedia]);
    $sewaDimulai = Rental::factory()->create([
        'car_id' => $mobilSewa->car_id,
        'status' => RentalStatus::PembayaranBerhasil,
        'start_date' => now()->subMinute(),
    ]);

    $mobilTerlambat = Car::factory()->create(['status' => CarStatus::Disewa]);
    $sewaTerlambat = Rental::factory()->create([
        'car_id' => $mobilTerlambat->car_id,
        'status' => RentalStatus::Berjalan,
        'end_date' => now()->subMinute(),
    ]);

    $this->artisan('rentals:tick')->assertSuccessful();

    expect($sewaDimulai->fresh()->status)->toBe(RentalStatus::Berjalan)
        ->and($mobilSewa->fresh()->status)->toBe(CarStatus::Disewa->value)
        ->and($sewaTerlambat->fresh()->status)->toBe(RentalStatus::Terlambat)
        ->and(BookingHistory::whereIn('rental_id', [$sewaDimulai->rental_id, $sewaTerlambat->rental_id])->count())->toBe(2);
});

it('menonaktifkan mobil saat tanggal jadwal nonaktif tiba', function (): void {
    $this->travelTo('2026-12-02 09:00:00');

    $mobilJatuhTempo = Car::factory()->create([
        'status' => CarStatus::Tersedia,
        'nonaktif_at' => '2026-12-02 00:00:00',
    ]);
    $mobilBelumJatuhTempo = Car::factory()->create([
        'status' => CarStatus::Tersedia,
        'nonaktif_at' => '2026-12-03 00:00:00',
    ]);

    $this->artisan('mobils:deactivate-scheduled')->assertSuccessful();

    expect($mobilJatuhTempo->fresh()->status)->toBe(CarStatus::Nonaktif->value)
        ->and($mobilBelumJatuhTempo->fresh()->status)->toBe(CarStatus::Tersedia->value);
});

it('memundurkan jadwal nonaktif ke hari setelah tanggal end_date rental terakhir', function (): void {
    $this->travelTo('2026-12-02 09:00:00');

    $mobil = Car::factory()->create([
        'status' => CarStatus::Tersedia,
        'nonaktif_at' => '2026-12-02 00:00:00',
    ]);
    Rental::factory()->for($mobil, 'mobil')->create([
        'status' => RentalStatus::PembayaranBerhasil,
        'start_date' => '2026-12-02 10:00:00',
        'end_date' => '2026-12-04 10:00:00',
        'expires_at' => null,
    ]);

    $this->artisan('mobils:deactivate-scheduled')->assertSuccessful();

    expect($mobil->fresh()->status)->toBe(CarStatus::Tersedia->value)
        ->and($mobil->fresh()->nonaktif_at->toDateTimeString())->toBe('2026-12-05 00:00:00');
});

it('memakai batas datetime penuh saat memulai dan menandai keterlambatan sewa', function (): void {
    $this->travelTo('2026-11-24 10:00:00');

    $mobilAkanMulai = Car::factory()->create(['status' => CarStatus::Tersedia]);
    $sewaAkanMulai = Rental::factory()->create([
        'car_id' => $mobilAkanMulai->car_id,
        'status' => RentalStatus::PembayaranBerhasil,
        'start_date' => now()->addMinute(),
    ]);

    $mobilTepatWaktu = Car::factory()->create(['status' => CarStatus::Disewa]);
    $sewaTepatWaktu = Rental::factory()->create([
        'car_id' => $mobilTepatWaktu->car_id,
        'status' => RentalStatus::Berjalan,
        'end_date' => now(),
    ]);

    $mobilLewatBatas = Car::factory()->create(['status' => CarStatus::Disewa]);
    $sewaLewatBatas = Rental::factory()->create([
        'car_id' => $mobilLewatBatas->car_id,
        'status' => RentalStatus::Berjalan,
        'end_date' => now()->subMinute(),
    ]);

    $this->artisan('rentals:tick')->assertSuccessful();

    expect($sewaAkanMulai->fresh()->status)->toBe(RentalStatus::PembayaranBerhasil)
        ->and($sewaTepatWaktu->fresh()->status)->toBe(RentalStatus::Berjalan)
        ->and($sewaLewatBatas->fresh()->status)->toBe(RentalStatus::Terlambat);

    $this->travelTo('2026-11-24 10:01:00');

    $this->artisan('rentals:tick')->assertSuccessful();

    expect($sewaAkanMulai->fresh()->status)->toBe(RentalStatus::Berjalan)
        ->and($mobilAkanMulai->fresh()->status)->toBe(CarStatus::Disewa->value)
        ->and($sewaTepatWaktu->fresh()->status)->toBe(RentalStatus::Terlambat);
});

it('menghapus mobil nonaktif yang tidak punya rental pemblokir', function (): void {
    $mobilDihapus = Car::factory()->create(['status' => CarStatus::Nonaktif]);
    $mobilDitahan = Car::factory()->create(['status' => CarStatus::Nonaktif]);

    Rental::factory()->create([
        'car_id' => $mobilDitahan->car_id,
        'status' => RentalStatus::MenungguPembayaran,
        'expires_at' => now()->addHours(2),
    ]);

    $this->artisan('mobils:purge-inactive')->assertSuccessful();

    $this->assertSoftDeleted('car', ['car_id' => $mobilDihapus->car_id]);
    $this->assertDatabaseHas('car', [
        'car_id' => $mobilDitahan->car_id,
        'status' => CarStatus::Nonaktif->value,
        'deleted_at' => null,
    ]);
});
