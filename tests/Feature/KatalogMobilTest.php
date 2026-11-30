<?php

use App\Enums\CarStatus;
use App\Models\Account;
use App\Models\Car;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('hides inactive cars from the catalog while keeping cars under repair', function () {
    $customer = Account::factory()->create();

    Car::factory()->create([
        'nama_mobil' => 'Avanza Tersedia',
        'status' => CarStatus::Tersedia->value,
    ]);
    Car::factory()->create([
        'nama_mobil' => 'Avanza Perbaikan',
        'status' => CarStatus::Perbaikan->value,
    ]);
    Car::factory()->create([
        'nama_mobil' => 'Avanza Nonaktif',
        'status' => CarStatus::Nonaktif->value,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog'))
        ->assertOk()
        ->assertSee('Avanza Tersedia')
        ->assertSee('Avanza Perbaikan')
        ->assertDontSee('Avanza Nonaktif');
});

it('hides a scheduled car from the catalog once its effective date arrives', function () {
    $this->travelTo('2026-12-02 09:00:00');

    $customer = Account::factory()->create();
    Car::factory()->create([
        'nama_mobil' => 'Avanza Jadwal Nonaktif',
        'status' => CarStatus::Tersedia->value,
        'nonaktif_at' => '2026-12-02 00:00:00',
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog'))
        ->assertOk()
        ->assertDontSee('Avanza Jadwal Nonaktif');
});

it('excludes inactive cars from the brand and type filter options', function () {
    $customer = Account::factory()->create();

    Car::factory()->create([
        'merk' => 'Toyota',
        'jenis' => 'MPV',
        'status' => CarStatus::Tersedia->value,
    ]);
    Car::factory()->create([
        'merk' => 'Mitsubishi',
        'jenis' => 'Coupe',
        'status' => CarStatus::Nonaktif->value,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog'))
        ->assertOk()
        ->assertSee('value="Toyota"', false)
        ->assertSee('value="MPV"', false)
        ->assertDontSee('value="Mitsubishi"', false)
        ->assertDontSee('value="Coupe"', false);
});

it('returns 404 when opening the detail page of an inactive car', function () {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => CarStatus::Nonaktif->value]);

    $this->actingAs($customer)
        ->get(route('customer.detail-mobil', $mobil->car_id))
        ->assertNotFound();
});

it('opens the detail page of cars shown in the catalog', function (CarStatus $status) {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => $status->value]);

    $this->actingAs($customer)
        ->get(route('customer.detail-mobil', $mobil->car_id))
        ->assertOk();
})->with([
    'tersedia' => [CarStatus::Tersedia],
    'disewa' => [CarStatus::Disewa],
    'perbaikan' => [CarStatus::Perbaikan],
]);

it('rejects direct booking steps for an inactive car', function (Closure $url) {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => CarStatus::Nonaktif->value]);

    $this->actingAs($customer)
        ->get($url($mobil))
        ->assertNotFound();
})->with([
    'pilih tanggal' => [fn (Car $mobil): string => route('customer.pilih-tanggal', ['id' => $mobil->car_id])],
    'ketersediaan mobil' => [fn (Car $mobil): string => route('customer.ketersediaan-mobil', [
        'id' => $mobil->car_id,
        'tanggal-mulai' => '2026-12-01',
        'tanggal-selesai' => '2026-12-02',
    ])],
]);

it('still lists inactive cars in the admin car data page', function () {
    $admin = Account::factory()->admin()->create();

    Car::factory()->create([
        'nama_mobil' => 'Avanza Nonaktif Admin',
        'status' => CarStatus::Nonaktif->value,
    ]);

    $this->actingAs($admin)
        ->get('/admin/data-mobil?status=Nonaktif')
        ->assertOk()
        ->assertSee('Avanza Nonaktif Admin');
});
