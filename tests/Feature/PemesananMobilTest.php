<?php

namespace Tests\Feature;

use App\Enums\HandoverMethod;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Models\Account;
use App\Models\Car;
use App\Models\Payment;
use App\Models\Rental;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PemesananCarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_alur_lengkap_f004_menyimpan_data_diri_di_rentals(): void
    {
        $customer = Account::factory()->create([
            'name' => 'Aku Customer',
            'no_hp' => '081234567890',
        ]);
        $mobil = Car::factory()->create([
            'status' => 'Tersedia',
            'harga_sewa' => 500000,
        ]);
        $mulai = now()->addDay()->toDateString();
        $selesai = now()->addDays(2)->toDateString();
        $tanggalMulai = Carbon::createFromFormat('Y-m-d', $mulai)->setTime(10, 0);
        $tanggalSelesai = Carbon::createFromFormat('Y-m-d', $selesai)->setTime(10, 0)->addDay();
        $labelTanggal = $tanggalMulai->format('d M Y H:i').' – '.$tanggalSelesai->format('d M Y H:i');

        $this->actingAs($customer);

        $this->get(route('customer.detail-mobil', [
            'mobil' => $mobil->car_id,
            'tanggal-mulai' => $mulai,
            'tanggal-selesai' => $selesai,
            'jam-mulai' => '10:00',
        ]))
            ->assertOk()
            ->assertSee('Pilih Mobil');

        $this->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => $mulai,
            'tanggal-selesai' => $selesai,
            'jam-mulai' => '10:00',
        ]))->assertOk()->assertSee('Mobil Tersedia');

        $this->get(route('customer.syarat'))->assertOk();
        $this->post(route('customer.syarat.store'), [])->assertSessionHasErrors('setuju_syarat');
        $this->post(route('customer.syarat.store'), ['setuju_syarat' => '1'])
            ->assertRedirect(route('customer.pilihan-layanan'));

        $this->post(route('customer.pilihan-layanan.store'), ['layanan' => 'lepas-kunci'])
            ->assertRedirect(route('customer.detail-layanan.lepas-kunci'));

        $this->get(route('customer.detail-layanan.lepas-kunci'))->assertOk();

        $this->post(route('customer.detail-layanan.store'), [
            'layanan' => 'lepas-kunci',
            'metode_penerimaan' => 'diantar',
            'lokasi_pengantaran' => 'Jl. Merdeka No. 1',
        ])->assertRedirect(route('customer.data-diri'));

        $this->get(route('customer.data-diri'))
            ->assertOk()
            ->assertSee('Aku Customer')
            ->assertSee('081234567890');

        $this->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Aku Customer',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
            'foto_ktp' => UploadedFile::fake()->image('ktp.jpg'),
            'foto_sim' => UploadedFile::fake()->image('sim.jpg'),
            'swafoto' => UploadedFile::fake()->image('selfie.jpg'),
        ])->assertRedirect(route('customer.ringkasan-pemesanan'));

        $this->get(route('customer.ringkasan-pemesanan'))
            ->assertOk()
            ->assertSee('Aku Customer')
            ->assertSee('Rp 1.000.000')
            ->assertSee($labelTanggal);

        $this->post(route('customer.ringkasan-pemesanan.store'))
            ->assertRedirect(route('customer.pilihan-pembayaran'));

        $rental = Rental::query()->firstOrFail();

        $this->assertSame(RentalStatus::MenungguPembayaran, $rental->status);
        $this->assertStringStartsWith('TRX-', $rental->trx_code);
        $this->assertSame($tanggalMulai->toDateTimeString(), $rental->start_date->toDateTimeString());
        $this->assertSame($tanggalSelesai->toDateTimeString(), $rental->end_date->toDateTimeString());
        $this->assertSame(2, $rental->duration);
        $this->assertSame(500000, $rental->price_per_day);
        $this->assertSame(1000000, $rental->subtotal);
        $this->assertSame(1000000, $rental->total_rental);
        $this->assertSame('Aku Customer', $rental->customer_name);
        $this->assertSame('1234567890123456', $rental->customer_nik);
        $this->assertSame('081234567890', $rental->customer_phone);
        $this->assertNotNull($rental->terms_accepted_at);
        $this->assertfalse(Schema::hasColumn('account', 'nik'));
        $this->assertDatabaseMissing('rental', [
            'rental_id' => $rental->rental_id,
            'customer_nik' => '1234567890123456',
        ]);
        $this->assertDatabaseHas('add_on', [
            'rental_id' => $rental->rental_id,
            'handover_method' => HandoverMethod::Diantar->value,
            'pickup_point' => 'Jl. Merdeka No. 1',
            'driver_fee' => 0,
        ]);
        $this->assertDatabaseHas('booking_history', [
            'rental_id' => $rental->rental_id,
            'sequence_no' => 1,
            'status' => RentalStatus::MenungguPembayaran->value,
        ]);
        $this->assertGreaterThan(now(), $rental->expires_at);
        $this->assertLessThanOrEqual(now()->addMinutes(30), $rental->expires_at);
        $this->assertStringStartsWith('verifikasi/sim/', $rental->customer_sim_photo);
        Storage::disk('local')->assertExists($rental->customer_ktp_photo);
        Storage::disk('local')->assertExists($rental->customer_sim_photo);
        Storage::disk('local')->assertExists($rental->customer_selfie_photo);

        $this->get(route('customer.pilihan-pembayaran'))
            ->assertOk()
            ->assertSee('Rp 1.000.000')
            ->assertSee($labelTanggal);
    }

    public function test_data_diri_tidak_valid_tidak_melanjutkan_pemesanan(): void
    {
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create(['status' => 'Tersedia']);

        $this->actingAs($customer);
        $this->simpanDraftHinggaDataDiri($mobil);

        $this->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Nama Salah',
            'nomor_hp' => '081234567890',
            'nik' => '12345',
            'foto_ktp' => UploadedFile::fake()->image('ktp.jpg'),
        ])->assertSessionHasErrors(['nik', 'foto_sim', 'swafoto']);

        $this->assertDatabaseCount('rental', 0);
    }

    public function test_tanggal_terblokir_tidak_dapat_dipesan(): void
    {
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create(['status' => 'Tersedia']);
        $mulai = now()->addDay()->toDateString();
        $selesai = now()->addDays(2)->toDateString();

        Rental::factory()->create([
            'car_id' => $mobil->car_id,
            'status' => RentalStatus::MenungguVerifikasi,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
        ]);

        $query = [
            'id' => $mobil->car_id,
            'tanggal-mulai' => $mulai,
            'tanggal-selesai' => $selesai,
            'jam-mulai' => '10:00',
        ];

        $this->actingAs($customer)->get(route('customer.ketersediaan-mobil', $query))
            ->assertRedirect(route('customer.detail-mobil', [
                'mobil' => $mobil->car_id,
                'tanggal-mulai' => $mulai,
                'tanggal-selesai' => $selesai,
                'jam-mulai' => '10:00',
            ]))
            ->assertSessionHas('modal_tidak_tersedia');
    }

    public function test_pembayaran_yang_sudah_kedaluwarsa_tidak_memblokir_tanggal(): void
    {
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create(['status' => 'Tersedia']);
        $mulai = now()->addDay()->toDateString();
        $selesai = now()->addDays(2)->toDateString();

        Rental::factory()->create([
            'car_id' => $mobil->car_id,
            'status' => RentalStatus::MenungguPembayaran,
            'start_date' => now()->addDay(),
            'end_date' => now()->addDays(2),
            'expires_at' => now()->subMinute(),
        ]);

        $this->actingAs($customer)->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => $mulai,
            'tanggal-selesai' => $selesai,
            'jam-mulai' => '10:00',
        ]))->assertOk()->assertSee('Mobil Tersedia');
    }

    public function test_halaman_qris_membuat_payment_sewa_dan_detail_qris(): void
    {
        $this->travelTo('2026-11-24 10:00:00');

        Http::preventStrayRequests();
        $orderId = null;
        Http::fake(function (HttpRequest $request) use (&$orderId) {
            $data = $request->data();
            $orderId = $data['transaction_details']['order_id'];

            return Http::response([
                'status_code' => '201',
                'order_id' => $orderId,
                'transaction_status' => 'pending',
                'actions' => [[
                    'name' => 'generate-qr-code',
                    'url' => 'https://sandbox.midtrans.test/qr/'.$orderId.'.png',
                ]],
            ], 201);
        });

        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::MenungguPembayaran,
            'total_rental' => 750000,
        ]);

        $this->actingAs($customer)
            ->withSession(['pemesanan_terakhir' => $rental->rental_id])
            ->get(route('customer.pembayaran-qris'))
            ->assertOk()
            ->assertSee('Rp 750.000')
            ->assertSee('https://sandbox.midtrans.test/qr/');

        $payment = $rental->payments()->firstOrFail();

        expect($payment->method)->toBe(PaymentMethod::QRIS)
            ->and($payment->type)->toBe(PaymentType::Sewa)
            ->and($payment->status)->toBe(PaymentStatus::MenungguPembayaran)
            ->and($payment->amount)->toBe(750000)
            ->and($payment->expires_at->toDateTimeString())->toBe('2026-11-24 10:10:00')
            ->and($payment->qris->qr_ref)->toBe($orderId)
            ->and($payment->qris->qr_code)->toBe('https://sandbox.midtrans.test/qr/'.$orderId.'.png')
            ->and($payment->qris->raw_payload['transaction_status'])->toBe('pending');

        expect($rental->fresh()->expires_at->toDateTimeString())->toBe('2026-11-24 10:10:00');

        Http::assertSent(function (HttpRequest $request) use ($rental): bool {
            $data = $request->data();

            return $request->url() === config('midtrans.base_url').'/v2/charge'
                && $data['payment_type'] === 'gopay'
                && $data['transaction_details']['gross_amount'] === $rental->total_rental
                && $data['gopay']['enable_callback'] === false
                && $data['custom_expiry']['expiry_duration'] === 10;
        });

        $this->assertDatabaseCount('payment', 1);
    }

    public function test_gagal_charge_midtrans_tidak_meninggalkan_payment(): void
    {
        Http::preventStrayRequests();
        Http::fake(['*/v2/charge' => Http::response(['status_code' => '500'], 500)]);

        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::MenungguPembayaran,
            'total_rental' => 750000,
        ]);

        $this->actingAs($customer)
            ->withSession(['pemesanan_terakhir' => $rental->rental_id])
            ->get(route('customer.pembayaran-qris'))
            ->assertRedirect(route('customer.pilihan-pembayaran'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('payment', 0);
        $this->assertDatabaseCount('qris', 0);
    }

    public function test_halaman_tunai_membuat_kode_dan_memakai_ulang_payment(): void
    {
        $this->travelTo('2026-11-24 10:00:00');

        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::MenungguPembayaran,
            'total_rental' => 500000,
        ]);

        $this->actingAs($customer)
            ->withSession(['pemesanan_terakhir' => $rental->rental_id])
            ->get(route('customer.pembayaran-tunai'))
            ->assertOk()
            ->assertSee('Rp 500.000')
            ->assertSee('id="tunai-timer"', false)
            ->assertSee('data-expires-at="2026-11-24T13:00:00+00:00"', false);

        $payment = $rental->payments()->firstOrFail();

        $kodePembayaran = $payment->cash->payment_code;
        $isiKode = Str::replace('TNI-', '', $kodePembayaran);

        expect($payment->method)->toBe(PaymentMethod::Tunai)
            ->and($payment->expires_at->toDateTimeString())->toBe('2026-11-24 13:00:00')
            ->and($kodePembayaran)->toMatch('/^TNI-[A-Z0-9]{4}-[A-Z0-9]{4}$/')
            ->and($isiKode)->toMatch('/[A-Z]/')->toMatch('/[0-9]/');

        expect($rental->fresh()->expires_at->toDateTimeString())->toBe('2026-11-24 13:00:00');

        $this->get(route('customer.pembayaran-tunai'))->assertOk();
        $this->assertDatabaseCount('payment', 1);
    }

    public function test_kode_pembayaran_tunai_tidak_sama_untuk_rental_berbeda(): void
    {
        $customer = Account::factory()->create();

        $rentalPertama = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::MenungguPembayaran,
        ]);
        $rentalKedua = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::MenungguPembayaran,
        ]);

        $this->actingAs($customer)
            ->withSession(['pemesanan_terakhir' => $rentalPertama->rental_id])
            ->get(route('customer.pembayaran-tunai'))
            ->assertOk();

        $this->withSession(['pemesanan_terakhir' => $rentalKedua->rental_id])
            ->get(route('customer.pembayaran-tunai'))
            ->assertOk();

        $kodePertama = $rentalPertama->payments()->firstOrFail()->cash->payment_code;
        $kodeKedua = $rentalKedua->payments()->firstOrFail()->cash->payment_code;

        expect($kodePertama)->not->toBe($kodeKedua);

        $this->assertDatabaseCount('cash', 2);
    }

    public function test_halaman_pembayaran_menolak_pesanan_milik_customer_lain(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'status' => RentalStatus::MenungguPembayaran,
        ]);

        $this->actingAs($customer)
            ->withSession(['pemesanan_terakhir' => $rental->rental_id])
            ->get(route('customer.pembayaran-qris'))
            ->assertRedirect(route('customer.katalog'));

        $this->assertDatabaseCount('payment', 0);
    }

    public function test_halaman_pembayaran_mengarahkan_ke_metode_payment_aktif(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::MenungguPembayaran,
        ]);
        $payment = Payment::factory()->create([
            'rental_id' => $rental->rental_id,
            'method' => PaymentMethod::Tunai,
            'status' => PaymentStatus::MenungguPembayaran,
        ]);
        $payment->cash()->create(['payment_code' => 'TNI-1234-5678']);

        $this->actingAs($customer)
            ->withSession(['pemesanan_terakhir' => $rental->rental_id])
            ->get(route('customer.pembayaran-qris'))
            ->assertRedirect(route('customer.pembayaran-tunai'));

        $this->assertDatabaseCount('payment', 1);
    }

    public function test_kode_transaksi_mengikuti_rental_id_terbesar(): void
    {
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create([
            'status' => 'Tersedia',
            'harga_sewa' => 500000,
        ]);

        $rentalLama = Rental::factory()->create([
            'car_id' => $mobil->car_id,
            'status' => RentalStatus::Selesai,
            'start_date' => now()->subDays(10),
            'end_date' => now()->subDays(8),
        ]);

        $this->actingAs($customer);
        $this->simpanDraftHinggaDataDiri($mobil);

        $this->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Aku Customer',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
            'foto_ktp' => UploadedFile::fake()->image('ktp.jpg'),
            'foto_sim' => UploadedFile::fake()->image('sim.jpg'),
            'swafoto' => UploadedFile::fake()->image('selfie.jpg'),
        ])->assertRedirect(route('customer.ringkasan-pemesanan'));

        $this->post(route('customer.ringkasan-pemesanan.store'))
            ->assertRedirect(route('customer.pilihan-pembayaran'));

        $rentalBaru = Rental::query()->whereKeyNot($rentalLama->getKey())->firstOrFail();

        $this->assertSame(
            'TRX-'.str_pad((string) $rentalBaru->rental_id, 6, '0', STR_PAD_LEFT),
            $rentalBaru->trx_code,
        );
    }

    public function test_dengan_sopir_menambahkan_biaya_sopir_ke_total(): void
    {
        config()->set('rental.driver_fee_per_day', 50000);

        $customer = Account::factory()->create();
        $mobil = Car::factory()->create([
            'status' => 'Tersedia',
            'harga_sewa' => 500000,
        ]);

        $this->actingAs($customer);
        $this->simpanDraftHinggaDataDiri($mobil, 'dengan-sopir');

        $this->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Aku Customer',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
            'foto_ktp' => UploadedFile::fake()->image('ktp.jpg'),
            'foto_sim' => UploadedFile::fake()->image('sim.jpg'),
            'swafoto' => UploadedFile::fake()->image('selfie.jpg'),
        ])->assertRedirect(route('customer.ringkasan-pemesanan'));

        $this->post(route('customer.ringkasan-pemesanan.store'))
            ->assertRedirect(route('customer.pilihan-pembayaran'));

        $rental = Rental::query()->firstOrFail();

        $this->assertSame(1000000, $rental->subtotal);
        $this->assertSame(1100000, $rental->total_rental);
        $this->assertDatabaseHas('add_on', [
            'rental_id' => $rental->rental_id,
            'handover_method' => null,
            'pickup_point' => 'Jl. Sudirman No. 2',
            'driver_fee' => 100000,
        ]);
    }

    public function test_pembuatan_rental_menyimpan_late_fee_per_hour_sesuai_nominal_denda_mobil(): void
    {
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create([
            'status' => 'Tersedia',
            'nominal_denda' => 35000,
        ]);

        $this->actingAs($customer);
        $this->simpanDraftHinggaDataDiri($mobil);

        $this->post(route('customer.data-diri.store'), [
            'nama_lengkap' => 'Aku Customer',
            'nomor_hp' => '081234567890',
            'nik' => '1234567890123456',
            'foto_ktp' => UploadedFile::fake()->image('ktp.jpg'),
            'foto_sim' => UploadedFile::fake()->image('sim.jpg'),
            'swafoto' => UploadedFile::fake()->image('selfie.jpg'),
        ])->assertRedirect(route('customer.ringkasan-pemesanan'));

        $this->post(route('customer.ringkasan-pemesanan.store'))
            ->assertRedirect(route('customer.pilihan-pembayaran'));

        $rental = Rental::query()->firstOrFail();

        $this->assertSame(35000, $rental->late_fee_per_hour);
        $this->assertDatabaseHas('rental', [
            'rental_id' => $rental->rental_id,
            'late_fee_per_hour' => 35000,
        ]);
    }

    public function test_tamu_tidak_dapat_membuka_halaman_pemesanan(): void
    {
        $mobil = Car::factory()->create();

        $this->get(route('customer.detail-mobil', $mobil))
            ->assertRedirect(route('customer.login'));
        $this->get(route('customer.ketersediaan-mobil', ['id' => $mobil->car_id]))
            ->assertRedirect(route('customer.login'));
        $this->get(route('customer.data-diri'))->assertRedirect(route('customer.login'));
    }

    /**
     * Menyiapkan draft dari C-08 sampai C-11 untuk pengujian C-12/C-13.
     */
    private function simpanDraftHinggaDataDiri(Car $mobil, string $layanan = 'lepas-kunci'): void
    {
        $this->get(route('customer.ketersediaan-mobil', [
            'id' => $mobil->car_id,
            'tanggal-mulai' => now()->addDay()->toDateString(),
            'tanggal-selesai' => now()->addDays(2)->toDateString(),
            'jam-mulai' => '10:00',
        ]))->assertOk();

        $this->post(route('customer.syarat.store'), ['setuju_syarat' => '1'])
            ->assertRedirect(route('customer.pilihan-layanan'));

        $this->post(route('customer.pilihan-layanan.store'), ['layanan' => $layanan]);

        if ($layanan === 'lepas-kunci') {
            $this->post(route('customer.detail-layanan.store'), [
                'layanan' => 'lepas-kunci',
                'metode_penerimaan' => 'diantar',
                'lokasi_pengantaran' => 'Jl. Merdeka No. 1',
            ])->assertRedirect(route('customer.data-diri'));

            return;
        }

        $this->post(route('customer.detail-layanan.store'), [
            'layanan' => 'dengan-sopir',
            'alamat_penjemputan' => 'Jl. Sudirman No. 2',
        ])->assertRedirect(route('customer.data-diri'));
    }
}
