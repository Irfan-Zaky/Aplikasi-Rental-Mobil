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
        ]))
        ->assertOk()
        ->assertSee('Car Tersedia')
        ->assertSessionHas('pemesanan_draft.car_id', $mobil->car_id);
});

it('keeps a scheduled car bookable before its effective date', function () {
    $this->travelTo('2026-12-01 09:00:00');

    $customer = Account::factory()->create();
    $mobil = Car::factory()->create([
        'merk' => 'Toyota',
        'nama_mobil' => 'Avanza',
        'status' => 'Tersedia',
        'nonaktif_at' => '2026-12-04 00:00:00',
    ]);

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => '2026-12-02',
            'tanggal-selesai' => '2026-12-03',
        ]))
        ->assertOk()
        ->assertSee('Car Tersedia')
        ->assertSessionHas('pemesanan_draft.car_id', $mobil->car_id);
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
    ];

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', $query))
        ->assertRedirect(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => $query['tanggal-mulai'],
            'tanggal-selesai' => $query['tanggal-selesai'],
        ]))
        ->assertSessionHas('modal_tidak_tersedia.nama_mobil', 'Toyota Avanza')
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
    ];

    $this->actingAs($customer)
        ->get(route('customer.ketersediaan-mobil', $query))
        ->assertRedirect(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => $query['tanggal-mulai'],
            'tanggal-selesai' => $query['tanggal-selesai'],
        ]))
        ->assertSessionHas('modal_tidak_tersedia.nama_mobil', 'Toyota Avanza')
        ->assertSessionMissing('pemesanan_draft.car_id');

    $this->get(route('customer.detail-mobil', [
        'mobil' => $mobil->car_id,
        'tanggal-mulai' => $query['tanggal-mulai'],
        'tanggal-selesai' => $query['tanggal-selesai'],
    ]))
        ->assertOk()
        ->assertSee('Car Tidak Tersedia')
        ->assertSee('Ganti Tanggal')
        ->assertSee('Ganti Car');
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
        ]))
        ->assertOk()
        ->assertSee('The tanggal-selesai field must be a date after or equal to tanggal-mulai.');
});
