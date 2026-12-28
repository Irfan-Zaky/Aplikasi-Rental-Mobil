<?php

namespace Tests\Feature;

use App\Enums\HandoverMethod;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Models\Account;
use App\Models\Car;
use App\Models\CarPhoto;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CustomerMainPagesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string}>
     */
    public static function halamanCustomer(): array
    {
        return [
            'beranda' => ['/customer/beranda'],
            'katalog' => ['/customer/katalog'],
            'riwayat' => ['/customer/riwayat'],
            'profil' => ['/customer/profil'],
        ];
    }

    /**
     * @return array<string, array{RentalStatus, int, int}>
     */
    public static function tahapStepper(): array
    {
        return [
            'menunggu pembayaran' => [RentalStatus::MenungguPembayaran, 1, 0],
            'menunggu verifikasi' => [RentalStatus::MenungguVerifikasi, 1, 0],
            'pembayaran berhasil' => [RentalStatus::PembayaranBerhasil, 2, 50],
            'berjalan' => [RentalStatus::Berjalan, 2, 50],
            'terlambat' => [RentalStatus::Terlambat, 2, 50],
            'selesai' => [RentalStatus::Selesai, 3, 100],
        ];
    }

    #[DataProvider('halamanCustomer')]
    public function test_tamu_diarahkan_ke_login_customer(string $url): void
    {
        $this->get($url)->assertRedirect(route('customer.login'));
    }

    #[DataProvider('halamanCustomer')]
    public function test_admin_tidak_dapat_membuka_halaman_customer(string $url): void
    {
        $admin = Account::factory()->admin()->create();

        $this->actingAs($admin)->get($url)->assertForbidden();
    }

    #[DataProvider('halamanCustomer')]
    public function test_customer_dapat_membuka_empat_halaman_utama(string $url): void
    {
        $customer = Account::factory()->create();

        $this->actingAs($customer)->get($url)->assertOk();
    }

    public function test_beranda_menampilkan_nama_customer_yang_login(): void
    {
        $customer = Account::factory()->create(['name' => 'Customer Beranda']);

        $this->actingAs($customer)->get(route('customer.beranda'))
            ->assertOk()
            ->assertSee('Customer Beranda');
    }

    public function test_tautan_detail_pesanan_di_beranda_membuka_detail_pesanan(): void
    {
        $customer = Account::factory()->create();
        $car = Car::factory()->create(['merk' => 'Toyota', 'nama_mobil' => 'Avanza']);
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'car_id' => $car->car_id,
            'start_date' => '2026-11-25 10:00:00',
            'end_date' => '2026-11-26 10:00:00',
        ]);

        $url = route('customer.detail-pesanan', ['id' => $rental->rental_id], false);

        $this->actingAs($customer)->get(route('customer.beranda'))
            ->assertOk()
            ->assertSee($url, false)
            ->assertSee('Toyota Avanza')
            ->assertSee('25 Nov 2026 10:00 - 26 Nov 2026 10:00')
            ->assertSee('Rp 1.000.000')
            ->assertSee('Menunggu Pembayaran');

        $this->get($url)
            ->assertOk()
            ->assertSee('Detail Pesanan')
            ->assertSee('25 Nov 2026 10:00 - 26 Nov 2026 10:00');
    }

    #[DataProvider('tahapStepper')]
    public function test_detail_pesanan_menampilkan_tahap_stepper_sesuai_status(RentalStatus $status, int $tahap, int $progres): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => $status,
        ]);

        $response = $this->actingAs($customer)->get(route('customer.detail-pesanan', ['id' => $rental->rental_id]));

        $response->assertOk()
            ->assertSee('data-tahap="'.$tahap.'"', false)
            ->assertSee('data-progress="'.$progres.'"', false)
            ->assertSee('data-stepper-track', false)
            ->assertSee('data-step="1" data-active="true"', false)
            ->assertSee('data-step="2" data-active="'.($tahap >= 2 ? 'true' : 'false').'"', false)
            ->assertSee('data-step="3" data-active="'.($tahap >= 3 ? 'true' : 'false').'"', false)
            ->assertSee('Menunggu<br>Pembayaran', false)
            ->assertSee('Pembayaran<br>Berhasil', false)
            ->assertSee('Selesai');
    }

    public function test_detail_pesanan_dibatalkan_menampilkan_alasan_dan_tidak_menunggu_konfirmasi(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::Dibatalkan,
            'booking_code' => null,
            'invoice_number' => null,
            'cancel_reason' => 'Data tidak sesuai',
            'cancelled_at' => '2026-11-24 10:00:00',
        ]);

        $response = $this->actingAs($customer)->get(route('customer.detail-pesanan', ['id' => $rental->rental_id]));

        $response->assertOk()
            ->assertSee('Pesanan Dibatalkan')
            ->assertSee('Data tidak sesuai')
            ->assertSee('Dibatalkan pada')
            ->assertDontSee('Menunggu konfirmasi pembayaran')
            ->assertDontSee('data-tahap', false)
            ->assertDontSee('Menunggu<br>Pembayaran', false);
    }

    public function test_profil_menampilkan_data_customer_yang_login(): void
    {
        $customer = Account::factory()->create([
            'name' => 'Customer Profil',
            'username' => 'customerprofil',
            'email' => 'profil@example.com',
            'no_hp' => '081111111111',
        ]);

        $this->actingAs($customer)->get(route('customer.profil'))
            ->assertOk()
            ->assertSee('Customer Profil')
            ->assertSee('customerprofil')
            ->assertSee('profil@example.com')
            ->assertSee('081111111111')
            ->assertDontSee('Akun Terverifikasi');
    }

    public function test_katalog_menampilkan_semua_mobil_yang_tidak_nonaktif(): void
    {
        $customer = Account::factory()->create();
        Car::factory()->create(['nama_mobil' => 'Avanza Satu', 'status' => 'Tersedia']);
        Car::factory()->create(['nama_mobil' => 'Brio Dua', 'status' => 'Tersedia']);

        $this->actingAs($customer)->get(route('customer.katalog'))
            ->assertOk()
            ->assertSee('Avanza Satu')
            ->assertSee('Brio Dua');
    }

    public function test_katalog_mengambil_data_dan_foto_utama_dari_database(): void
    {
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create([
            'merk' => 'MerkUnikDatabase',
            'nama_mobil' => 'ModelUnikDatabase',
            'jenis' => 'SUV',
            'status' => 'Tersedia',
            'harga_sewa' => 725000,
            'spesifikasi' => 'Spesifikasi Unik Database',
        ]);
        CarPhoto::create([
            'car_id' => $mobil->car_id,
            'path_foto' => 'mobil-fotos/foto-unik-database.jpg',
            'is_utama' => true,
        ]);

        $this->actingAs($customer)->get(route('customer.katalog'))
            ->assertOk()
            ->assertSee('MerkUnikDatabase ModelUnikDatabase')
            ->assertSee('Spesifikasi Unik Database')
            ->assertSee('725.000')
            ->assertSee('mobil-fotos/foto-unik-database.jpg')
            ->assertSee('1 mobil')
            ->assertDontSee('Toyota Avanza');
    }

    public function test_detail_mobil_menampilkan_carousel_banyak_foto_dengan_foto_utama_di_urutan_pertama(): void
    {
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create([
            'merk' => 'Toyota',
            'nama_mobil' => 'Avanza Carousel',
            'status' => 'Tersedia',
        ]);

        // Foto 1: Bukan utama
        CarPhoto::create([
            'car_id' => $mobil->car_id,
            'path_foto' => 'mobil-fotos/foto-samping.jpg',
            'is_utama' => false,
        ]);

        // Foto 2: Utama (favorit)
        CarPhoto::create([
            'car_id' => $mobil->car_id,
            'path_foto' => 'mobil-fotos/foto-favorit-utama.jpg',
            'is_utama' => true,
        ]);

        // Foto 3: Bukan utama
        CarPhoto::create([
            'car_id' => $mobil->car_id,
            'path_foto' => 'mobil-fotos/foto-interior.jpg',
            'is_utama' => false,
        ]);

        // Di halaman katalog, card tetap menampilkan foto utama / favorit
        $this->actingAs($customer)->get(route('customer.katalog'))
            ->assertOk()
            ->assertSee('mobil-fotos/foto-favorit-utama.jpg')
            ->assertDontSee('mobil-fotos/foto-samping.jpg');

        // Di halaman detail mobil, carousel memuat semua foto
        $respDetail = $this->actingAs($customer)->get(route('customer.detail-mobil', $mobil));
        $respDetail->assertOk();
        $respDetail->assertSee('carSlider');
        $respDetail->assertSee('mobil-fotos/foto-favorit-utama.jpg');
        $respDetail->assertSee('mobil-fotos/foto-samping.jpg');
        $respDetail->assertSee('mobil-fotos/foto-interior.jpg');
        $respDetail->assertSee('★ Utama');
    }

    public function test_katalog_pencarian_kata_kunci(): void
    {
        $customer = Account::factory()->create();
        Car::factory()->create(['merk' => 'Toyota', 'nama_mobil' => 'Avanza Veloz', 'status' => 'Tersedia']);
        Car::factory()->create(['merk' => 'Honda', 'nama_mobil' => 'Civic Turbo', 'status' => 'Tersedia']);

        $response = $this->actingAs($customer)->get(route('customer.katalog', ['keyword' => 'Veloz']));
        $response->assertOk();
        $response->assertSee('Avanza Veloz');
        $response->assertDontSee('Civic Turbo');
    }

    public function test_katalog_filter_merk_menampilkan_pilihan_dropdown_dan_dapat_difilter(): void
    {
        $customer = Account::factory()->create();
        Car::factory()->create(['merk' => 'Daihatsu', 'nama_mobil' => 'Rocky', 'status' => 'Tersedia']);
        Car::factory()->create(['merk' => 'Mitsubishi', 'nama_mobil' => 'Xpander', 'status' => 'Tersedia']);

        // Verifikasi opsi select berisi merk yang ada di database
        $respKatalog = $this->actingAs($customer)->get(route('customer.katalog'));
        $respKatalog->assertOk();
        $respKatalog->assertSee('<option value="Daihatsu"', false);
        $respKatalog->assertSee('<option value="Mitsubishi"', false);
        $respKatalog->assertSee('modal-filter-merk');
        $respKatalog->assertSee('daftar-merk');
        $respKatalog->assertSee('input-filter-merk');
        $respKatalog->assertSee('list="daftar-merk"', false);

        // Filter dengan merk Daihatsu
        $respFilter = $this->actingAs($customer)->get(route('customer.katalog', ['merk' => 'Daihatsu']));
        $respFilter->assertOk();
        $respFilter->assertSee('Rocky');
        $respFilter->assertDontSee('Xpander');
    }

    public function test_katalog_filter_jenis_menampilkan_pilihan_dan_dapat_difilter(): void
    {
        $customer = Account::factory()->create();
        Car::factory()->create(['jenis' => 'SUV', 'nama_mobil' => 'Car SUV', 'status' => 'Tersedia']);
        Car::factory()->create(['jenis' => 'Sedan', 'nama_mobil' => 'Car Sedan', 'status' => 'Tersedia']);

        $respKatalog = $this->actingAs($customer)->get(route('customer.katalog'));
        $respKatalog->assertOk();
        $respKatalog->assertSee('modal-filter-jenis');
        $respKatalog->assertSee('daftar-jenis');
        $respKatalog->assertSee('<option value="SUV"', false);
        $respKatalog->assertSee('<option value="Sedan"', false);

        // Filter jenis SUV
        $respFilter = $this->actingAs($customer)->get(route('customer.katalog', ['jenis' => 'SUV']));
        $respFilter->assertOk();
        $respFilter->assertSee('Car SUV');
        $respFilter->assertDontSee('Car Sedan');
    }

    public function test_katalog_filter_rentang_harga_min_dan_max(): void
    {
        $customer = Account::factory()->create();
        Car::factory()->create(['nama_mobil' => 'Car Murah', 'harga_sewa' => 250000, 'status' => 'Tersedia']);
        Car::factory()->create(['nama_mobil' => 'Car Sedang', 'harga_sewa' => 500000, 'status' => 'Tersedia']);
        Car::factory()->create(['nama_mobil' => 'Car Mahal', 'harga_sewa' => 1000000, 'status' => 'Tersedia']);

        $response = $this->actingAs($customer)->get(route('customer.katalog', [
            'harga_min' => 400000,
            'harga_max' => 600000,
        ]));
        $response->assertOk();
        $response->assertSee('modal-filter-harga');
        $response->assertSee('Batas Terendah (Rp)');
        $response->assertSee('Batas Tertinggi (Rp)');
        $response->assertSee('Car Sedang');
        $response->assertDontSee('Car Murah');
        $response->assertDontSee('Car Mahal');
    }

    public function test_katalog_dapat_menggabungkan_semua_filter_dalam_satu_form(): void
    {
        $customer = Account::factory()->create();
        Car::factory()->create([
            'merk' => 'Toyota', 'nama_mobil' => 'Avanza Cocok', 'jenis' => 'SUV', 'harga_sewa' => 500000,
            'status' => 'Tersedia',
        ]);
        Car::factory()->create([
            'merk' => 'Toyota', 'nama_mobil' => 'Agya MPs', 'jenis' => 'MPV', 'harga_sewa' => 500000,
            'status' => 'Tersedia',
        ]);
        Car::factory()->create([
            'merk' => 'Honda', 'nama_mobil' => 'BR-V Cocok', 'jenis' => 'SUV', 'harga_sewa' => 500000,
            'status' => 'Tersedia',
        ]);
        Car::factory()->create([
            'merk' => 'Toyota', 'nama_mobil' => 'Fortuner Mahal', 'jenis' => 'SUV', 'harga_sewa' => 900000,
            'status' => 'Tersedia',
        ]);

        $response = $this->actingAs($customer)->get(route('customer.katalog', [
            'keyword' => 'Cocok',
            'merk' => 'Toyota',
            'jenis' => 'SUV',
            'harga_min' => 400000,
            'harga_max' => 600000,
        ]));

        $response->assertOk()
            ->assertSee('form-filter-katalog')
            ->assertSee('Avanza Cocok')
            ->assertDontSee('Agya MPs')
            ->assertDontSee('BR-V Cocok')
            ->assertDontSee('Fortuner Mahal');
    }

    public function test_katalog_menampilkan_semua_mobil_tanpa_paginasi(): void
    {
        $customer = Account::factory()->create();
        $cars = Car::factory()->count(12)->create(['status' => 'Tersedia']);

        $response = $this->actingAs($customer)->get(route('customer.katalog'));

        $response->assertOk()->assertSee('12 mobil');
        foreach ($cars as $mobil) {
            $response->assertSee($mobil->nama_mobil);
        }
    }

    public function test_katalog_tombol_semua_menampilkan_seluruh_mobil(): void
    {
        $customer = Account::factory()->create();
        Car::factory()->create(['nama_mobil' => 'Car A', 'status' => 'Tersedia']);
        Car::factory()->create(['nama_mobil' => 'Car B', 'status' => 'Tersedia']);

        $response = $this->actingAs($customer)->get(route('customer.katalog'));
        $response->assertOk();
        $response->assertSee('Car A');
        $response->assertSee('Car B');
        $response->assertSee('btn-semua');
    }

    public function test_route_katalog_lama_mengarah_ke_katalog_customer(): void
    {
        $customer = Account::factory()->create();

        $this->actingAs($customer)->get('/katalog')
            ->assertRedirect(route('customer.katalog'));
    }

    public function test_tamu_diarahkan_ke_login_customer_saat_membuka_edit_profil(): void
    {
        $this->get(route('customer.edit-profil'))
            ->assertRedirect(route('customer.login'));
    }

    public function test_admin_tidak_dapat_membuka_form_edit_profil_customer(): void
    {
        $admin = Account::factory()->admin()->create();

        $this->actingAs($admin)->get(route('customer.edit-profil'))
            ->assertForbidden();
    }

    public function test_admin_tidak_dapat_melihat_form_login_customer(): void
    {
        $admin = Account::factory()->admin()->create();

        $this->actingAs($admin)->get(route('customer.login'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_customer_tidak_dapat_melihat_form_login_admin(): void
    {
        $customer = Account::factory()->create();

        $this->actingAs($customer)->get(route('login'))
            ->assertRedirect(route('customer.beranda'));
    }

    public function test_customer_login_lewat_form_admin_tetap_diarahkan_ke_beranda_customer(): void
    {
        $customer = Account::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'password',
        ]);

        $response = $this->post('/admin/login', [
            'login' => 'customer@example.com',
            'password' => 'password',
        ]);

        $response->assertRedirect(route('customer.beranda'));
        $this->assertAuthenticatedAs($customer);
        $this->get('/admin/dashboard')->assertForbidden();
    }

    public function test_customer_dapat_memperbarui_profilnya(): void
    {
        $customer = Account::factory()->create([
            'name' => 'Nama Lama',
            'username' => 'namalama',
            'email' => 'lama@example.com',
            'no_hp' => '081222222222',
        ]);

        $response = $this->actingAs($customer)->post(route('customer.edit-profil.update'), [
            'name' => 'Nama Baru',
            'username' => 'NamaBaru',
            'email' => 'baru@example.com',
            'no_hp' => '081333333333',
        ]);

        $response->assertRedirect(route('customer.profil'));
        $this->assertDatabaseHas('account', [
            'account_id' => $customer->account_id,
            'name' => 'Nama Baru',
            'username' => 'namabaru',
            'email' => 'baru@example.com',
            'no_hp' => '081333333333',
        ]);
    }

    public function test_profil_menolak_username_yang_sudah_dipakai(): void
    {
        Account::factory()->create(['username' => 'sudahdipakai']);
        $customer = Account::factory()->create(['username' => 'punyaku']);

        $this->actingAs($customer)->from(route('customer.edit-profil'))
            ->post(route('customer.edit-profil.update'), [
                'name' => $customer->name,
                'username' => 'sudahdipakai',
                'email' => $customer->email,
                'no_hp' => $customer->no_hp,
            ])
            ->assertRedirect(route('customer.edit-profil'))
            ->assertSessionHasErrors('username');
    }

    public function test_customer_dapat_mengganti_password_lewat_profil(): void
    {
        $customer = Account::factory()->create(['password' => 'password']);

        $this->actingAs($customer)->post(route('customer.edit-profil.update'), [
            'name' => $customer->name,
            'username' => $customer->username,
            'email' => $customer->email,
            'no_hp' => $customer->no_hp,
            'password' => 'password-baru',
            'password_confirmation' => 'password-baru',
        ])->assertRedirect(route('customer.profil'));

        $this->assertTrue(Hash::check('password-baru', $customer->fresh()->password));
    }

    public function test_profil_menolak_nomor_hp_yang_sudah_dipakai(): void
    {
        Account::factory()->create(['no_hp' => '081444444444']);
        $customer = Account::factory()->create(['no_hp' => '081555555555']);

        $this->actingAs($customer)->from(route('customer.edit-profil'))
            ->post(route('customer.edit-profil.update'), [
                'name' => $customer->name,
                'username' => $customer->username,
                'email' => $customer->email,
                'no_hp' => '081444444444',
            ])
            ->assertRedirect(route('customer.edit-profil'))
            ->assertSessionHasErrors('no_hp');
    }

    public function test_admin_tidak_dapat_memperbarui_profil_customer(): void
    {
        $admin = Account::factory()->admin()->create();

        $this->actingAs($admin)->post(route('customer.edit-profil.update'), [
            'name' => 'Admin Menyamar',
            'email' => $admin->email,
            'no_hp' => $admin->no_hp,
        ])->assertForbidden();
    }

    public function test_beranda_menampilkan_foto_profil_bulat(): void
    {
        $customer = Account::factory()->create(['photo_profil' => 'profil/avatar.jpg']);

        $this->actingAs($customer)->get(route('customer.beranda'))
            ->assertOk()
            ->assertSee('rounded-circle', false)
            ->assertSee('storage/profil/avatar.jpg', false);
    }

    public function test_edit_profil_menampilkan_pratinjau_dan_pilihan_hapus_saat_foto_ada(): void
    {
        $customer = Account::factory()->create(['photo_profil' => 'profil/avatar.jpg']);

        $this->actingAs($customer)->get(route('customer.edit-profil'))
            ->assertOk()
            ->assertSee('id="preview-foto-profil"', false)
            ->assertSee('storage/profil/avatar.jpg', false)
            ->assertSee('name="hapus_foto_profil"', false);
    }

    public function test_edit_profil_tidak_menampilkan_pilihan_hapus_saat_belum_ada_foto(): void
    {
        $customer = Account::factory()->create(['photo_profil' => null]);

        $this->actingAs($customer)->get(route('customer.edit-profil'))
            ->assertOk()
            ->assertDontSee('name="hapus_foto_profil"', false);
    }

    public function test_customer_dapat_menghapus_foto_profil(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profil/lama.jpg', 'isi lama');

        $customer = Account::factory()->create(['photo_profil' => 'profil/lama.jpg']);

        $this->actingAs($customer)->post(route('customer.edit-profil.update'), [
            'name' => $customer->name,
            'username' => $customer->username,
            'email' => $customer->email,
            'no_hp' => $customer->no_hp,
            'hapus_foto_profil' => 1,
        ])->assertRedirect(route('customer.profil'));

        $this->assertNull($customer->fresh()->photo_profil);
        Storage::disk('public')->assertMissing('profil/lama.jpg');
    }

    public function test_customer_dapat_mengganti_foto_profil_lama(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profil/lama.jpg', 'isi lama');

        $customer = Account::factory()->create(['photo_profil' => 'profil/lama.jpg']);

        $this->actingAs($customer)->post(route('customer.edit-profil.update'), [
            'name' => $customer->name,
            'username' => $customer->username,
            'email' => $customer->email,
            'no_hp' => $customer->no_hp,
            'photo_profil' => UploadedFile::fake()->image('baru.jpg'),
        ])->assertRedirect(route('customer.profil'));

        $pathBaru = $customer->fresh()->photo_profil;

        $this->assertNotNull($pathBaru);
        $this->assertStringStartsWith('profil/', $pathBaru);
        Storage::disk('public')->assertMissing('profil/lama.jpg');
        Storage::disk('public')->assertExists($pathBaru);
    }

    public function test_detail_pesanan_menampilkan_tautan_invoice_saat_invoice_sudah_terbit(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'booking_code' => 'BK-ABC123',
            'invoice_number' => 'INV-2026-0001',
            'invoice_issued_at' => '2026-11-24 10:00:00',
        ]);

        $this->actingAs($customer)
            ->get(route('customer.detail-pesanan', ['id' => $rental->rental_id]))
            ->assertOk()
            ->assertSee('INV-2026-0001')
            ->assertSee(route('customer.invoice', ['id' => $rental->rental_id], false), false)
            ->assertSee('Lihat Invoice');
    }

    public function test_detail_pesanan_tidak_menampilkan_tautan_invoice_saat_invoice_belum_terbit(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'booking_code' => null,
            'invoice_number' => null,
            'invoice_issued_at' => null,
        ]);

        $this->actingAs($customer)
            ->get(route('customer.detail-pesanan', ['id' => $rental->rental_id]))
            ->assertOk()
            ->assertSee('Menunggu konfirmasi pembayaran')
            ->assertDontSee('Lihat Invoice');
    }

    public function test_tamu_diarahkan_ke_login_saat_membuka_invoice(): void
    {
        $this->get(route('customer.invoice', ['id' => 1]))
            ->assertRedirect(route('customer.login'));
    }

    public function test_admin_tidak_dapat_membuka_invoice_customer(): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create([
            'invoice_number' => 'INV-2026-0001',
            'invoice_issued_at' => '2026-11-24 10:00:00',
        ]);

        $this->actingAs($admin)
            ->get(route('customer.invoice', ['id' => $rental->rental_id]))
            ->assertForbidden();
    }

    public function test_customer_dapat_melihat_invoice_miliknya_setelah_terbit(): void
    {
        $customer = Account::factory()->create();
        $car = Car::factory()->create([
            'merk' => 'Toyota',
            'nama_mobil' => 'Avanza',
            'harga_sewa' => 450000,
        ]);
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'car_id' => $car->car_id,
            'booking_code' => 'BK-7N4X9K',
            'invoice_number' => 'INV-2026-0001',
            'invoice_issued_at' => '2026-11-24 10:00:00',
            'customer_name' => 'Budi Santoso',
            'start_date' => '2026-10-12 10:00:00',
            'end_date' => '2026-10-15 10:00:00',
            'duration' => 3,
            'price_per_day' => 450000,
            'subtotal' => 1350000,
            'total_rental' => 1400000,
            'self_driver' => true,
        ]);
        $rental->addOn()->create([
            'driver_fee' => 50000,
            'pickup_point' => 'Bandara',
            'handover_method' => HandoverMethod::Diantar,
        ]);
        $rental->payments()->create([
            'type' => PaymentType::Sewa,
            'method' => PaymentMethod::QRIS,
            'amount' => 1400000,
            'status' => PaymentStatus::Berhasil,
            'paid_at' => '2026-11-24 10:00:00',
        ]);

        $this->actingAs($customer)
            ->get(route('customer.invoice', ['id' => $rental->rental_id]))
            ->assertOk()
            ->assertSee('Invoice')
            ->assertSee('INV-2026-0001')
            ->assertSee('BK-7N4X9K')
            ->assertSee('Budi Santoso')
            ->assertSee('Toyota Avanza')
            ->assertSee('12 Oct 2026 10:00 - 15 Oct 2026 10:00')
            ->assertSee('Lepas Kunci')
            ->assertSee('Dibayar via QRIS')
            ->assertSee('Rp 1.400.000')
            ->assertSee('Rp 450.000')
            ->assertSee('Rp 1.350.000')
            ->assertSee('Biaya sopir')
            ->assertSee('Rp 50.000')
            ->assertSee(route('customer.detail-pesanan', ['id' => $rental->rental_id], false), false);
    }

    public function test_customer_tidak_dapat_melihat_invoice_yang_belum_terbit(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'invoice_number' => null,
            'invoice_issued_at' => null,
        ]);

        $this->actingAs($customer)
            ->get(route('customer.invoice', ['id' => $rental->rental_id]))
            ->assertNotFound();
    }

    public function test_customer_tidak_dapat_melihat_invoice_milik_customer_lain(): void
    {
        $pemilik = Account::factory()->create();
        $penyusup = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $pemilik->account_id,
            'invoice_number' => 'INV-2026-0001',
            'invoice_issued_at' => '2026-11-24 10:00:00',
        ]);

        $this->actingAs($penyusup)
            ->get(route('customer.invoice', ['id' => $rental->rental_id]))
            ->assertNotFound();
    }

    public function test_detail_pesanan_tidak_menampilkan_tautan_pembayaran_saat_rental_sudah_dikonfirmasi(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::PembayaranBerhasil,
            'booking_code' => 'BK-ABC123',
            'invoice_number' => 'INV-2026-0001',
            'invoice_issued_at' => '2026-11-24 10:00:00',
        ]);

        $payment = $rental->payments()->create([
            'type' => PaymentType::Sewa,
            'method' => PaymentMethod::QRIS,
            'amount' => $rental->total_rental,
            'status' => PaymentStatus::Berhasil,
            'paid_at' => '2026-11-24 10:00:00',
        ]);
        $payment->qris()->create([
            'qr_ref' => 'QR-TEST-0001',
            'qr_code' => 'https://example.test/qris.png',
        ]);

        $this->actingAs($customer)
            ->get(route('customer.detail-pesanan', ['id' => $rental->rental_id]))
            ->assertOk()
            ->assertSee('Lihat Invoice')
            ->assertDontSee('Lihat Pembayaran');
    }

    public function test_detail_pesanan_menampilkan_rincian_denda_saat_pengembalian_terlambat(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::Selesai,
            'price_per_day' => 500000,
            'duration' => 2,
            'subtotal' => 1000000,
            'total_rental' => 1050000,
            'late_fee' => 60000,
        ]);
        $rental->addOn()->create([
            'driver_fee' => 50000,
            'handover_method' => HandoverMethod::AmbilDiGarasi,
        ]);

        $this->actingAs($customer)
            ->get(route('customer.detail-pesanan', ['id' => $rental->rental_id]))
            ->assertOk()
            ->assertSee('Subtotal sewa')
            ->assertSee('Rp 1.000.000')
            ->assertSee('Biaya sopir')
            ->assertSee('Rp 50.000')
            ->assertSee('Denda keterlambatan')
            ->assertSee('Rp 60.000')
            ->assertSee('Rp 1.110.000');
    }

    public function test_detail_pesanan_tidak_menampilkan_denda_saat_tidak_terlambat(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::Selesai,
            'late_fee' => 0,
        ]);

        $this->actingAs($customer)
            ->get(route('customer.detail-pesanan', ['id' => $rental->rental_id]))
            ->assertOk()
            ->assertSee('Subtotal sewa')
            ->assertDontSee('Denda keterlambatan');
    }

    public function test_invoice_menampilkan_denda_dan_total_setelah_denda(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'invoice_number' => 'INV-2026-0002',
            'invoice_issued_at' => '2026-11-24 10:00:00',
            'subtotal' => 1350000,
            'total_rental' => 1400000,
            'late_fee' => 60000,
        ]);

        $this->actingAs($customer)
            ->get(route('customer.invoice', ['id' => $rental->rental_id]))
            ->assertOk()
            ->assertSee('Denda keterlambatan')
            ->assertSee('Rp 60.000')
            ->assertSee('Rp 1.460.000');
    }
}
