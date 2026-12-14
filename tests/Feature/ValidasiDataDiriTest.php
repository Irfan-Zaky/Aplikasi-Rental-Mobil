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
        ->assertRedirect(route('customer.data-diri'));

    $this->get(route('customer.data-diri'))
        ->assertOk()
        ->assertSee('Data belum bisa dilanjutkan')
        ->assertSee('NIK harus terdiri dari 16 digit angka.')
        ->assertSee('value="12345"', false);

    expect(session('pemesanan_draft.customer'))->toBeNull();
});

it('mewajibkan ketiga dokumen saat pengisian pertama', function () {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);

    $this->actingAs($customer)
        ->withSession(['pemesanan_draft' => ['car_id' => $mobil->car_id]])
        ->from(route('customer.data-diri'))
        ->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Nama Penyewa',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
        ])
        ->assertRedirect(route('customer.data-diri'))
        ->assertSessionHasErrors(['foto_ktp', 'foto_sim', 'swafoto']);
});

it('memakai ulang dokumen draft saat submit ulang tanpa file baru', function () {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);

    $dokumen = [
        'foto_ktp' => 'verifikasi/ktp/ktp-lama.jpg',
        'foto_sim' => 'verifikasi/sim/sim-lama.jpg',
        'swafoto' => 'verifikasi/selfie/selfie-lama.jpg',
    ];

    foreach ($dokumen as $path) {
        Storage::disk('local')->put($path, 'dokumen');
    }

    $response = $this->actingAs($customer)
        ->withSession(['pemesanan_draft' => [
            'car_id' => $mobil->car_id,
            'customer' => $dokumen,
        ]])
        ->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Nama Penyewa',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
        ]);

    $response->assertRedirect(route('customer.ringkasan-pemesanan'));
    $response->assertSessionHasNoErrors();

    foreach ($dokumen as $kunci => $path) {
        expect(session("pemesanan_draft.customer.{$kunci}"))->toBe($path);
        Storage::disk('local')->assertExists($path);
    }
});

it('mengganti hanya dokumen yang dipilih ulang dan menghapus file lama', function () {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);

    $pathLama = [
        'foto_ktp' => 'verifikasi/ktp/ktp-lama.jpg',
        'foto_sim' => 'verifikasi/sim/sim-lama.jpg',
        'swafoto' => 'verifikasi/selfie/selfie-lama.jpg',
    ];

    foreach ($pathLama as $path) {
        Storage::disk('local')->put($path, 'dokumen');
    }

    $response = $this->actingAs($customer)
        ->withSession(['pemesanan_draft' => [
            'car_id' => $mobil->car_id,
            'customer' => $pathLama,
        ]])
        ->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Nama Penyewa',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
            'foto_ktp' => UploadedFile::fake()->image('ktp-baru.jpg'),
        ]);

    $response->assertRedirect(route('customer.ringkasan-pemesanan'));
    $response->assertSessionHasNoErrors();

    $ktpBaru = session('pemesanan_draft.customer.foto_ktp');

    expect(str_starts_with($ktpBaru, 'verifikasi/ktp/'))->toBeTrue()
        ->and($ktpBaru)->not->toBe($pathLama['foto_ktp']);

    Storage::disk('local')->assertExists($ktpBaru);
    Storage::disk('local')->assertMissing($pathLama['foto_ktp']);
    Storage::disk('local')->assertExists($pathLama['foto_sim']);
    Storage::disk('local')->assertExists($pathLama['swafoto']);

    expect(session('pemesanan_draft.customer.foto_sim'))->toBe($pathLama['foto_sim'])
        ->and(session('pemesanan_draft.customer.swafoto'))->toBe($pathLama['swafoto']);
});

it('tetap mewajibkan dokumen bila file draft sudah tidak ada di disk', function () {
    $customer = Account::factory()->create();
    $mobil = Car::factory()->create(['status' => 'Tersedia']);

    $this->actingAs($customer)
        ->withSession(['pemesanan_draft' => [
            'car_id' => $mobil->car_id,
            'customer' => [
                'foto_ktp' => 'verifikasi/ktp/hilang.jpg',
                'foto_sim' => 'verifikasi/sim/hilang.jpg',
                'swafoto' => 'verifikasi/selfie/hilang.jpg',
            ],
        ]])
        ->from(route('customer.data-diri'))
        ->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Nama Penyewa',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
        ])
        ->assertRedirect(route('customer.data-diri'))
        ->assertSessionHasErrors(['foto_ktp', 'foto_sim', 'swafoto']);
});
