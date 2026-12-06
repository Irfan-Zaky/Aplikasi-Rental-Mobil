<?php

use App\Enums\CarStatus;
use App\Enums\RentalStatus;
use App\Models\Account;
use App\Models\Car;
use App\Models\Rental;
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
        'tanggal-mulai' => '2027-12-01',
        'tanggal-selesai' => '2027-12-02',
    ])],
]);

it('keeps a booked car in the catalog with a Disewa badge and disables booking', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();

    Car::factory()->create([
        'nama_mobil' => 'Avanza Bebas',
        'status' => CarStatus::Tersedia->value,
    ]);
    $terboking = Car::factory()->create([
        'nama_mobil' => 'Avanza Terboking',
        'status' => CarStatus::Tersedia->value,
    ]);

    Rental::factory()->for($terboking, 'mobil')->create([
        'status' => RentalStatus::PembayaranBerhasil,
        'start_date' => '2026-12-06 00:00:00',
        'end_date' => '2026-12-08 23:59:59',
        'expires_at' => null,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog', [
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('Avanza Bebas')
        ->assertSee('Avanza Terboking')
        ->assertSee('Disewa')
        ->assertSee('Tidak tersedia untuk tanggal ini')
        ->assertSee('data-tersedia="1"', false)
        ->assertSee('data-tersedia="0"', false)
        ->assertDontSee('href="'.route('customer.detail-mobil', $terboking->car_id), false);
});

it('shows an explicit apply button and reset link for the catalog date range', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();

    $this->actingAs($customer)
        ->get(route('customer.katalog'))
        ->assertOk()
        ->assertSee('id="btn-terapkan-tanggal"', false)
        ->assertSee('id="info-rentang-tanggal"', false)
        ->assertSee('Terapkan');

    $this->actingAs($customer)
        ->get(route('customer.katalog', [
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('id="btn-terapkan-tanggal"', false)
        ->assertSee('Hapus');
});

it('shows a currently rented car for dates after its rental ends', function () {
    $this->travelTo('2026-12-04 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'nama_mobil' => 'Avanza Sedang Disewa',
        'status' => CarStatus::Disewa->value,
    ]);

    Rental::factory()->for($mobil, 'mobil')->create([
        'status' => RentalStatus::Berjalan,
        'start_date' => '2026-12-01 00:00:00',
        'end_date' => '2026-12-03 23:59:59',
        'expires_at' => null,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog', [
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('Avanza Sedang Disewa')
        ->assertSee('Tersedia');
});

it('keeps a car visible in the date filtered catalog when its rental has finished', function () {
    $this->travelTo('2026-12-10 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'nama_mobil' => 'Avanza Sudah Selesai',
        'status' => CarStatus::Tersedia->value,
    ]);

    Rental::factory()->for($mobil, 'mobil')->create([
        'status' => RentalStatus::Selesai,
        'start_date' => '2026-12-06 00:00:00',
        'end_date' => '2026-12-08 23:59:59',
        'expires_at' => null,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog', [
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('Avanza Sudah Selesai');
});

it('ignores an invalid catalog date range', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    Car::factory()->create([
        'nama_mobil' => 'Avanza Tetap Tampil',
        'status' => CarStatus::Tersedia->value,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog', [
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-06',
        ]))
        ->assertOk()
        ->assertSee('Avanza Tetap Tampil')
        ->assertDontSee('Tidak tersedia untuk tanggal ini')
        ->assertSee('data-tersedia="1"', false);
});

it('keeps cars under repair visible but disabled when the catalog is filtered by date', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    Car::factory()->create([
        'nama_mobil' => 'Avanza Perbaikan Tanggal',
        'status' => CarStatus::Perbaikan->value,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog'))
        ->assertOk()
        ->assertSee('Avanza Perbaikan Tanggal')
        ->assertSee('Sedang dalam perbaikan');

    $this->actingAs($customer)
        ->get(route('customer.katalog', [
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('Avanza Perbaikan Tanggal')
        ->assertSee('Perbaikan')
        ->assertSee('Sedang dalam perbaikan')
        ->assertSee('data-tersedia="0"', false);
});

it('disables the booking button on the detail page when the car is booked for the dates', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'status' => CarStatus::Tersedia->value,
    ]);

    Rental::factory()->for($mobil, 'mobil')->create([
        'status' => RentalStatus::PembayaranBerhasil,
        'start_date' => '2026-12-06 00:00:00',
        'end_date' => '2026-12-08 23:59:59',
        'expires_at' => null,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-06',
            'tanggal-selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('Disewa')
        ->assertSee('Mobil tidak tersedia untuk tanggal yang dipilih')
        ->assertSee('disabled', false);
});

it('keeps the booking button enabled on the detail page when the car is available for the dates', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'status' => CarStatus::Tersedia->value,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-06',
            'tanggal-selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('Pilih Car')
        ->assertDontSee('Mobil tidak tersedia untuk tanggal yang dipilih');
});

it('passes the selected catalog dates to the car detail page', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    Car::factory()->create([
        'nama_mobil' => 'Avanza Bawa Tanggal',
        'status' => CarStatus::Tersedia->value,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.katalog', [
            'tanggal_mulai' => '2026-12-06',
            'tanggal_selesai' => '2026-12-08',
        ]))
        ->assertOk()
        ->assertSee('tanggal-mulai=2026-12-06', false)
        ->assertSee('tanggal-selesai=2026-12-08', false);
});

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
