<?php

use App\Enums\RentalStatus;
use App\Models\Account;
use App\Models\Car;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('shows the availability screen and saves the draft when the car is free', function () {
    $this->travelTo('2026-11-23 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'merk' => 'Toyota',
        'nama_mobil' => 'Avanza',
        'status' => 'Tersedia',
    ]);

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-11-26',
            'tanggal-selesai' => '2026-11-27',
            'jam-mulai' => '10:00',
        ]))
        ->assertOk()
        ->assertSee('Mobil Tersedia')
        ->assertSee('26 Nov 2026 10:00')
        ->assertSee('28 Nov 2026 10:00')
        ->assertSessionHas('pemesanan_draft.car_id', $mobil->car_id);
});

it('keeps a scheduled car bookable before its effective date', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'merk' => 'Toyota',
        'nama_mobil' => 'Avanza',
        'status' => 'Tersedia',
        'nonaktif_at' => '2026-12-05 00:00:00',
    ]);

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-02',
            'tanggal-selesai' => '2026-12-03',
            'jam-mulai' => '10:00',
        ]))
        ->assertOk()
        ->assertSee('Mobil Tersedia')
        ->assertSessionHas('pemesanan_draft.car_id', $mobil->car_id);
});

it('menyimpan waktu mulai dan selesai sewa lengkap dengan jam', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'status' => 'Tersedia',
        'harga_sewa' => 500000,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-12',
            'tanggal-selesai' => '2026-12-14',
            'jam-mulai' => '10:00',
        ]))
        ->assertOk()
        ->assertSee('12 Dec 2026 10:00')
        ->assertSee('15 Dec 2026 10:00')
        ->assertSee('jam-mulai=10%3A00', false)
        ->assertSessionHas('pemesanan_draft.start_date', '2026-12-12 10:00:00')
        ->assertSessionHas('pemesanan_draft.end_date', '2026-12-15 10:00:00')
        ->assertSessionHas('pemesanan_draft.duration', 3)
        ->assertSessionHas('pemesanan_draft.subtotal', 1500000)
        ->assertSessionHas('pemesanan_draft.tanggal_mulai', '2026-12-12')
        ->assertSessionHas('pemesanan_draft.tanggal_selesai', '2026-12-14')
        ->assertSessionHas('pemesanan_draft.jam_mulai', '10:00');
});

it('menyimpan rentang satu hari tepat 24 jam', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'status' => 'Tersedia',
        'harga_sewa' => 400000,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-28',
            'tanggal-selesai' => '2026-12-28',
            'jam-mulai' => '10:00',
        ]))
        ->assertOk()
        ->assertSee('28 Dec 2026 10:00')
        ->assertSee('29 Dec 2026 10:00')
        ->assertSessionHas('pemesanan_draft.start_date', '2026-12-28 10:00:00')
        ->assertSessionHas('pemesanan_draft.end_date', '2026-12-29 10:00:00')
        ->assertSessionHas('pemesanan_draft.duration', 1)
        ->assertSessionHas('pemesanan_draft.subtotal', 400000);
});

it('rejects invalid jam mulai formats', function (string $jamMulai) {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);
    $urlDetail = route('customer.detail-mobil', ['mobil' => $mobil->car_id]);

    $this->from($urlDetail)
        ->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-02',
            'tanggal-selesai' => '2026-12-02',
            'jam-mulai' => $jamMulai,
        ]))
        ->assertSessionHasErrors('jam-mulai');

    $this->assertDatabaseCount('rental', 0);
})->with([
    'pemisah titik' => ['10.00'],
    'jam di luar rentang' => ['25:00'],
    'menit di luar rentang' => ['10:60'],
    'menyertakan detik' => ['10:00:00'],
]);

it('links back from the terms page using the original date inputs', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-12',
            'tanggal-selesai' => '2026-12-14',
            'jam-mulai' => '10:00',
        ]))
        ->assertOk();

    $this->get(route('customer.syarat'))
        ->assertOk()
        ->assertSee('tanggal-mulai=2026-12-12', false)
        ->assertSee('tanggal-selesai=2026-12-14', false)
        ->assertSee('jam-mulai=10%3A00', false)
        ->assertDontSee('tanggal-selesai=2026-12-15', false);
});

it('requires jam mulai and rejects a start time in the past', function () {
    $this->travelTo('2026-12-01 09:30:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);
    $urlDetail = route('customer.detail-mobil', ['mobil' => $mobil->car_id]);

    $this->from($urlDetail)
        ->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-02',
            'tanggal-selesai' => '2026-12-02',
        ]))
        ->assertSessionHasErrors('jam-mulai');

    $this->from($urlDetail)
        ->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-01',
            'tanggal-selesai' => '2026-12-01',
            'jam-mulai' => '09:00',
        ]))
        ->assertSessionHasErrors('tanggal-mulai');

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-01',
            'tanggal-selesai' => '2026-12-01',
            'jam-mulai' => '09:30',
        ]))
        ->assertOk()
        ->assertSee('Mobil Tersedia');

    $this->assertDatabaseCount('rental', 0);
});

it('rejects dates that reach the scheduled deactivation date', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'merk' => 'Toyota',
        'nama_mobil' => 'Avanza',
        'status' => 'Tersedia',
        'nonaktif_at' => '2026-12-04 00:00:00',
    ]);

    $query = [
        'id' => $mobil->car_id,
        'tanggal-mulai' => '2026-12-04',
        'tanggal-selesai' => '2026-12-05',
        'jam-mulai' => '10:00',
    ];

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', $query))
        ->assertRedirect(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => $query['tanggal-mulai'],
            'tanggal-selesai' => $query['tanggal-selesai'],
            'jam-mulai' => $query['jam-mulai'],
        ]))
        ->assertSessionHas('modal_tidak_tersedia.nama_mobil', 'Toyota Avanza')
        ->assertSessionHas('modal_tidak_tersedia.tanggal_mulai', '04 Dec 2026 10:00')
        ->assertSessionHas('modal_tidak_tersedia.tanggal_selesai', '06 Dec 2026 10:00')
        ->assertSessionMissing('pemesanan_draft.car_id');
});

it('opens the S-01 modal and leaves the draft empty when the car is already booked', function () {
    $this->travelTo('2026-11-23 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'merk' => 'Toyota',
        'nama_mobil' => 'Avanza',
        'status' => 'Tersedia',
    ]);

    Rental::factory()->for($mobil, 'mobil')->create([
        'status' => RentalStatus::PembayaranBerhasil,
        'start_date' => '2026-11-23 00:00:00',
        'end_date' => '2026-11-25 23:59:59',
        'expires_at' => null,
    ]);

    $query = [
        'id' => $mobil->car_id,
        'tanggal-mulai' => '2026-11-23',
        'tanggal-selesai' => '2026-11-23',
        'jam-mulai' => '10:00',
    ];

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', $query))
        ->assertRedirect(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => $query['tanggal-mulai'],
            'tanggal-selesai' => $query['tanggal-selesai'],
            'jam-mulai' => $query['jam-mulai'],
        ]))
        ->assertSessionHas('modal_tidak_tersedia.nama_mobil', 'Toyota Avanza')
        ->assertSessionMissing('pemesanan_draft.car_id');

    $this->get(route('customer.detail-mobil', [
        'mobil' => $mobil->car_id,
        'tanggal-mulai' => $query['tanggal-mulai'],
        'tanggal-selesai' => $query['tanggal-selesai'],
        'jam-mulai' => $query['jam-mulai'],
    ]))
        ->assertOk()
        ->assertSee('Car Tidak Tersedia')
        ->assertSee('Ganti Tanggal')
        ->assertSee('Ganti Car');
});

it('treats a rental ending exactly at the new start time as a conflict', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'merk' => 'Toyota',
        'nama_mobil' => 'Avanza Batas Waktu',
        'status' => 'Tersedia',
    ]);

    Rental::factory()->for($mobil, 'mobil')->create([
        'status' => RentalStatus::PembayaranBerhasil,
        'start_date' => '2026-12-05 10:00:00',
        'end_date' => '2026-12-06 10:00:00',
        'expires_at' => null,
    ]);

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-06',
            'tanggal-selesai' => '2026-12-06',
            'jam-mulai' => '10:00',
        ]))
        ->assertRedirect(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-06',
            'tanggal-selesai' => '2026-12-06',
            'jam-mulai' => '10:00',
        ]))
        ->assertSessionHas('modal_tidak_tersedia');

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-06',
            'tanggal-selesai' => '2026-12-06',
            'jam-mulai' => '10:01',
        ]))
        ->assertOk()
        ->assertSee('Mobil Tersedia');
});

it('shows validation errors on the detail page when the end date precedes the start date', function () {
    $this->travelTo('2026-11-23 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);

    $urlDetail = route('customer.detail-mobil', ['mobil' => $mobil->car_id]);

    $this->from($urlDetail)
        ->actingAs($customer)
        ->followingRedirects()
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-11-24',
            'tanggal-selesai' => '2026-11-23',
            'jam-mulai' => '10:00',
        ]))
        ->assertOk()
        ->assertSee('The tanggal-selesai field must be a date after or equal to tanggal-mulai.');
});
