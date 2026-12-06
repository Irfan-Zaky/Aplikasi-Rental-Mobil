<?php

use App\Models\Account;
use App\Models\Car;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
});

it('menampilkan pesan kesalahan saat NIK kurang dari 16 digit', function () {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);

    $this->actingAs($customer)
        ->withSession(['pemesanan_draft' => ['car_id' => $mobil->car_id]])
        ->from(route('customer.data-diri'))
        ->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Nama Penyewa',
            'nomor_hp' => '081234567890',
            'nik' => '12345',
            'foto_ktp' => UploadedFile::fake()->image('ktp.jpg'),
            'foto_sim' => UploadedFile::fake()->image('sim.jpg'),
            'swafoto' => UploadedFile::fake()->image('swafoto.jpg'),
        ])
        ->assertRedirect(route('customer.data-diri'))
        ->assertSessionHasErrors(['nik' => 'NIK harus terdiri dari 16 digit angka.']);

    $this->get(route('customer.data-diri'))
        ->assertOk()
        ->assertSee('Data belum bisa dilanjutkan')
        ->assertSee('NIK harus terdiri dari 16 digit angka.')
        ->assertSee('value="12345"', false);

    expect(session('pemesanan_draft.customer'))->toBeNull();
});
