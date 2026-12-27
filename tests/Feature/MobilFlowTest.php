<?php

namespace Tests\Feature;

use App\Enums\CarStatus;
use App\Enums\RentalStatus;
use App\Models\Account;
use App\Models\Car;
use App\Models\CarPhoto;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CarFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_data_mobil_memiliki_tautan_tambah_mobil(): void
    {
        $this->authenticateAsAdmin();

        $response = $this->get('/admin/data-mobil');

        $response->assertOk()
            ->assertSee('Tambah Mobil')
            ->assertSee(route('admin.data-mobil.create'), false);
    }

    public function test_foto_mobil_mengikuti_host_dan_skema_permintaan(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['nama_mobil' => 'Mobil Tunnel']);
        CarPhoto::factory()->create([
            'car_id' => $mobil->car_id,
            'is_utama' => true,
            'path_foto' => 'mobil-fotos/tunnel.jpg',
        ]);

        $this->get('https://tunnel.example.test/admin/data-mobil')
            ->assertOk()
            ->assertSee('https://tunnel.example.test/storage/mobil-fotos/tunnel.jpg', false);
    }

    public function test_foto_mobil_di_detail_dan_edit_mengikuti_host_dan_skema_permintaan(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create();
        CarPhoto::factory()->create([
            'car_id' => $mobil->car_id,
            'is_utama' => true,
            'path_foto' => 'mobil-fotos/tunnel.jpg',
        ]);

        $this->get('https://tunnel.example.test/admin/data-mobil/'.$mobil->car_id)
            ->assertOk()
            ->assertSee('https://tunnel.example.test/storage/mobil-fotos/tunnel.jpg', false);

        $this->get('https://tunnel.example.test/admin/data-mobil/'.$mobil->car_id.'/edit')
            ->assertOk()
            ->assertSee('https://tunnel.example.test/storage/mobil-fotos/tunnel.jpg', false);
    }

    public function test_daftar_mobil_diurutkan_dari_car_id_terbesar(): void
    {
        $this->authenticateAsAdmin();

        $waktu = now()->subDay();

        Car::factory()->create([
            'nama_mobil' => 'Mobil Lama',
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ]);
        Car::factory()->create([
            'nama_mobil' => 'Mobil Baru',
            'created_at' => $waktu,
            'updated_at' => $waktu,
        ]);

        $konten = $this->get('/admin/data-mobil')
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($konten, 'Mobil Lama'),
            strpos($konten, 'Mobil Baru'),
            'Mobil dengan car_id terbesar harus tampil lebih awal.',
        );
    }

    public function test_pencarian_keyword_dan_filter_menampilkan_hanya_mobil_yang_cocok(): void
    {
        $this->authenticateAsAdmin();

        Car::factory()->create([
            'merk' => 'Toyota',
            'nama_mobil' => 'Avanza',
            'jenis' => 'MPV',
            'status' => 'Tersedia',
            'nomor_polisi' => 'B 1111 AAA',
        ]);
        Car::factory()->create([
            'merk' => 'Daihatsu',
            'nama_mobil' => 'Xenia',
            'jenis' => 'MPV',
            'status' => 'Tersedia',
            'nomor_polisi' => 'B 2222 BBB',
        ]);

        $response = $this->get('/admin/data-mobil?keyword=Avanza&jenis=MPV&status=Tersedia');

        $response->assertOk()
            ->assertSee('Avanza')
            ->assertDontSee('Xenia');
    }

    public function test_halaman_tambah_mobil_menampilkan_form_simpan_kendaraan(): void
    {
        $this->authenticateAsAdmin();

        $response = $this->get('/admin/data-mobil/create');

        $response->assertOk()
            ->assertSee('Simpan Kendaraan')
            ->assertSee(route('admin.data-mobil.store'), false)
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSee('id="modalFotoMobil"', false)
            ->assertSee('id="input-foto-modal"', false)
            ->assertSee('id="kotak-upload-foto"', false);
    }

    public function test_status_mobil_yang_dapat_diubah_admin_diterima(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        foreach (CarStatus::editable() as $status) {
            $this->post('/admin/data-mobil', [
                'merk' => 'Toyota',
                'nama' => 'Mobil '.$status->value,
                'jenis' => 'MPV',
                'transmisi' => 'Otomatis',
                'jenis_bahan_bakar' => 'Pertalite',
                'tahun_pembuatan' => 2020,
                'nominal_denda' => 50000,
                'status' => $status->value,
                'harga' => 100000,
                'plat' => 'B '.fake()->unique()->numerify('#### AAA'),
                'spesifikasi' => 'Spesifikasi mobil',
                'foto_utama' => '0',
                'fotos' => [UploadedFile::fake()->image('mobil.jpg')],
            ])->assertSessionDoesntHaveErrors('status');
        }

        $this->assertSame(
            collect(CarStatus::editable())->pluck('value')->sort()->values()->all(),
            Car::query()->pluck('status')->sort()->values()->all(),
        );
    }

    public function test_status_disewa_tidak_bisa_dipilih_saat_membuat_mobil(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $this->from('/admin/data-mobil/create')->post('/admin/data-mobil', [
            'merk' => 'Toyota',
            'nama' => 'Mobil Disewa Manual',
            'jenis' => 'MPV',
            'transmisi' => 'Otomatis',
            'jenis_bahan_bakar' => 'Pertalite',
            'tahun_pembuatan' => 2020,
            'nominal_denda' => 50000,
            'status' => CarStatus::Disewa->value,
            'harga' => 100000,
            'plat' => 'B 7777 DIS',
            'spesifikasi' => 'Spesifikasi mobil',
            'foto_utama' => '0',
            'fotos' => [UploadedFile::fake()->image('mobil.jpg')],
        ])->assertRedirect('/admin/data-mobil/create')
            ->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('car', ['nomor_polisi' => 'B 7777 DIS']);
    }

    public function test_status_disewa_tidak_bisa_diubah_manual_lewat_edit(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => CarStatus::Tersedia->value]);

        $this->from(route('admin.data-mobil.edit', $mobil))
            ->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
                'status' => CarStatus::Disewa->value,
            ]))
            ->assertRedirect(route('admin.data-mobil.edit', $mobil))
            ->assertSessionHasErrors('status');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => CarStatus::Tersedia->value,
        ]);
    }

    public function test_mobil_yang_sedang_disewa_tetap_bisa_disimpan_dengan_status_disewa(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => CarStatus::Disewa->value]);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'status' => CarStatus::Disewa->value,
        ]))->assertRedirect('/admin/data-mobil');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => CarStatus::Disewa->value,
        ]);
    }

    public function test_status_perawatan_ditolak_karena_bukan_nilai_enum(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $this->from('/admin/data-mobil/create')->post('/admin/data-mobil', [
            'merk' => 'Toyota',
            'nama' => 'Mobil Status Lama',
            'jenis' => 'MPV',
            'transmisi' => 'Otomatis',
            'jenis_bahan_bakar' => 'Pertalite',
            'tahun_pembuatan' => 2020,
            'nominal_denda' => 50000,
            'status' => 'Perawatan',
            'harga' => 100000,
            'plat' => 'B 9999 ZZZ',
            'spesifikasi' => 'Spesifikasi mobil',
            'fotos' => [UploadedFile::fake()->image('mobil.jpg')],
        ])->assertRedirect('/admin/data-mobil/create')
            ->assertSessionHasErrors('status');

        $this->assertDatabaseMissing('car', ['nomor_polisi' => 'B 9999 ZZZ']);
    }

    public function test_payload_valid_menyimpan_mobil_beserta_foto_utama(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $response = $this->post('/admin/data-mobil', [
            'merk' => 'Toyota',
            'nama' => 'Avanza',
            'jenis' => 'MPV',
            'transmisi' => 'Manual',
            'jenis_bahan_bakar' => 'Pertamax',
            'tahun_pembuatan' => 2024,
            'nominal_denda' => 100000,
            'status' => 'Tersedia',
            'harga' => 525000,
            'plat' => 'B 1234 ABC',
            'spesifikasi' => 'Otomatis, 7 penumpang, bensin.',
            'foto_utama' => '1',
            'fotos' => [
                UploadedFile::fake()->image('depan.jpg', 20, 20),
                UploadedFile::fake()->image('belakang.jpg', 20, 20),
            ],
        ]);

        $mobil = Car::firstOrFail();
        $fotoUtama = $mobil->fotos()->where('is_utama', true)->firstOrFail();

        $response->assertRedirect('/admin/data-mobil');
        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'merk' => 'Toyota',
            'nama_mobil' => 'Avanza',
            'jenis' => 'MPV',
            'status' => 'Tersedia',
            'harga_sewa' => 525000,
            'nomor_polisi' => 'B 1234 ABC',
            'tahun_pembuatan' => 2024,
            'jenis_bahan_bakar' => 'Pertamax',
            'transmisi' => 'Manual',
            'nominal_denda' => 100000,
            'kapasitas_penumpang' => 7,
        ]);
        $fotoPertama = $mobil->fotos()->orderBy('photo_id')->firstOrFail();

        $this->assertSame(2, $mobil->fotos()->count());
        $this->assertNotSame($fotoPertama->path_foto, $fotoUtama->path_foto);
        Storage::disk('public')->assertExists($fotoUtama->path_foto);
    }

    public function test_halaman_detail_dan_edit_menampilkan_data_mobil(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create([
            'jenis' => 'MPV',
            'tahun_pembuatan' => 2020,
            'jenis_bahan_bakar' => 'Pertalite',
            'transmisi' => 'Otomatis',
            'nominal_denda' => 50000,
            'kapasitas_penumpang' => 7,
        ]);
        CarPhoto::factory()->create([
            'car_id' => $mobil->car_id,
            'is_utama' => true,
        ]);

        $this->get(route('admin.data-mobil.show', $mobil))
            ->assertOk()
            ->assertSee($mobil->nama_mobil)
            ->assertSee($mobil->kode_mobil)
            ->assertSee('id="carouselCarPhoto"', false)
            ->assertSee('value="2020"', false)
            ->assertSee('Rp 50.000')
            ->assertSee('value="Otomatis" selected>', false)
            ->assertSee('value="Pertalite" selected>', false)
            ->assertSee('value="7"', false);

        $this->get(route('admin.data-mobil.edit', $mobil))
            ->assertOk()
            ->assertSee($mobil->nama_mobil)
            ->assertSee(route('admin.data-mobil.update', $mobil), false)
            ->assertSee('id="foto-utama-lama"', false)
            ->assertSee('id="foto-lama-container"', false)
            ->assertSee('id="modalFotoMobil"', false)
            ->assertSee('value="2020"', false)
            ->assertSee('value="50000"', false)
            ->assertSee('value="Otomatis" selected>', false)
            ->assertSee('value="Pertalite" selected>', false)
            ->assertSee('value="7"', false);
    }

    public function test_edit_mobil_menyimpan_kelima_field_baru(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create([
            'jenis' => 'MPV',
            'tahun_pembuatan' => 2020,
            'jenis_bahan_bakar' => 'Pertalite',
            'transmisi' => 'Otomatis',
            'nominal_denda' => 50000,
            'kapasitas_penumpang' => 7,
        ]);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'jenis' => 'Hatchback',
            'tahun_pembuatan' => 2022,
            'jenis_bahan_bakar' => 'Pertamax',
            'transmisi' => 'Manual',
            'nominal_denda' => 75000,
            'kapasitas_penumpang' => 5,
        ]))->assertRedirect('/admin/data-mobil');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'jenis' => 'Hatchback',
            'tahun_pembuatan' => 2022,
            'jenis_bahan_bakar' => 'Pertamax',
            'transmisi' => 'Manual',
            'nominal_denda' => 75000,
            'kapasitas_penumpang' => 5,
        ]);
    }

    public function test_edit_mobil_mengganti_foto_utama_di_antara_foto_lama(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create();
        $fotoPertama = CarPhoto::factory()->for($mobil)->create(['is_utama' => true]);
        $fotoKedua = CarPhoto::factory()->for($mobil)->create(['is_utama' => false]);

        $response = $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil) + [
            'foto_lama' => [$fotoPertama->photo_id, $fotoKedua->photo_id],
            'foto_utama_lama' => $fotoKedua->photo_id,
        ]);

        $response->assertRedirect('/admin/data-mobil');
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotoPertama->photo_id, 'is_utama' => false]);
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotoKedua->photo_id, 'is_utama' => true]);
    }

    public function test_edit_mobil_tanpa_foto_utama_lama_tetap_mempertahankan_foto_utama(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create();
        $fotoPertama = CarPhoto::factory()->for($mobil)->create(['is_utama' => false]);
        $fotoFavorit = CarPhoto::factory()->for($mobil)->create(['is_utama' => true]);

        $response = $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil) + [
            'foto_lama' => [$fotoPertama->photo_id, $fotoFavorit->photo_id],
        ]);

        $response->assertRedirect('/admin/data-mobil');
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotoPertama->photo_id, 'is_utama' => false]);
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotoFavorit->photo_id, 'is_utama' => true]);
    }

    public function test_edit_mobil_menyimpan_foto_lama_sebagai_utama_saat_foto_baru_diunggah(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $mobil = Car::factory()->create();
        $fotoLama = CarPhoto::factory()->for($mobil)->create(['is_utama' => true]);

        $response = $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil) + [
            'foto_lama' => [$fotoLama->photo_id],
            'foto_utama_lama' => $fotoLama->photo_id,
            'foto_utama' => '1',
            'fotos' => [
                UploadedFile::fake()->image('depan.jpg', 20, 20),
                UploadedFile::fake()->image('belakang.jpg', 20, 20),
            ],
        ]);

        $response->assertRedirect('/admin/data-mobil');
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotoLama->photo_id, 'is_utama' => true]);
        $this->assertSame(3, $mobil->fotos()->count());
        $mobil->fotos()->where('photo_id', '!=', $fotoLama->photo_id)->each(function (CarPhoto $foto): void {
            $this->assertDatabaseHas('car_photo', ['photo_id' => $foto->photo_id, 'is_utama' => false]);
        });
    }

    public function test_edit_mobil_memilih_foto_utama_dari_foto_yang_baru_diunggah(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $mobil = Car::factory()->create();

        $response = $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil) + [
            'foto_lama' => [''],
            'foto_utama' => '1',
            'fotos' => [
                UploadedFile::fake()->image('depan.jpg', 20, 20),
                UploadedFile::fake()->image('belakang.jpg', 20, 20),
            ],
        ]);

        $response->assertRedirect('/admin/data-mobil');
        $fotos = $mobil->fotos()->orderBy('photo_id')->get();
        $this->assertCount(2, $fotos);
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotos[0]->photo_id, 'is_utama' => false]);
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotos[1]->photo_id, 'is_utama' => true]);
    }

    public function test_edit_mobil_menghapus_foto_lama_yang_tidak_lagi_ada_di_modal(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create();
        $fotoDihapus = CarPhoto::factory()->for($mobil)->create(['is_utama' => true]);
        $fotoDitambah = CarPhoto::factory()->for($mobil)->create(['is_utama' => false]);

        $response = $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil) + [
            'foto_lama' => [$fotoDitambah->photo_id],
            'foto_utama_lama' => $fotoDitambah->photo_id,
        ]);

        $response->assertRedirect('/admin/data-mobil');
        $this->assertDatabaseMissing('car_photo', ['photo_id' => $fotoDihapus->photo_id]);
        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotoDitambah->photo_id, 'is_utama' => true]);
    }

    public function test_edit_mobil_tanpa_parameter_foto_mempertahankan_foto_utama(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create();
        $fotoUtama = CarPhoto::factory()->for($mobil)->create(['is_utama' => true]);

        $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil))
            ->assertRedirect('/admin/data-mobil');

        $this->assertDatabaseHas('car_photo', ['photo_id' => $fotoUtama->photo_id, 'is_utama' => true]);
    }

    public function test_edit_mobil_menolak_foto_utama_dari_mobil_lain(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create();
        $fotoCarLain = CarPhoto::factory()->create(['is_utama' => true]);

        $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil) + [
            'foto_lama' => [$fotoCarLain->photo_id],
            'foto_utama_lama' => $fotoCarLain->photo_id,
        ])->assertSessionHasErrors(['foto_lama.0', 'foto_utama_lama']);
    }

    public function test_hapus_mobil_tanpa_transaksi_aktif_melakukan_soft_delete(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $mobil = Car::factory()->create();
        $foto = CarPhoto::factory()->create(['car_id' => $mobil->car_id]);
        Storage::disk('public')->put($foto->path_foto, 'isi foto');

        $response = $this->delete(route('admin.data-mobil.destroy', $mobil));

        $response->assertRedirect('/admin/data-mobil');
        $this->assertSoftDeleted('car', ['car_id' => $mobil->car_id]);
        $this->assertDatabaseHas('car_photo', ['photo_id' => $foto->photo_id]);
        Storage::disk('public')->assertExists($foto->path_foto);
        $this->assertDatabaseMissing('car', ['car_id' => $mobil->car_id, 'deleted_at' => null]);
    }

    public function test_hapus_mobil_dengan_transaksi_aktif_menjadikannya_nonaktif(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => 'Tersedia']);
        Rental::factory()->create([
            'car_id' => $mobil->car_id,
            'status' => RentalStatus::MenungguVerifikasi,
        ]);

        $this->delete(route('admin.data-mobil.destroy', $mobil))
            ->assertRedirect('/admin/data-mobil');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => 'Nonaktif',
            'deleted_at' => null,
        ]);
    }

    public function test_payload_kosong_ditolak_dan_tidak_menyimpan_data(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $response = $this->from('/admin/data-mobil/create')
            ->post('/admin/data-mobil', []);

        $response->assertRedirect('/admin/data-mobil/create')
            ->assertSessionHasErrors([
                'merk',
                'nama',
                'jenis',
                'transmisi',
                'jenis_bahan_bakar',
                'tahun_pembuatan',
                'nominal_denda',
                'status',
                'harga',
                'plat',
                'spesifikasi',
                'fotos',
            ]);
        $this->assertSame(0, Car::count());
        Storage::disk('public')->assertEmpty();
    }

    public function test_field_baru_mobil_ditolak_saat_tidak_valid(): void
    {
        $this->authenticateAsAdmin();
        Storage::fake('public');

        $this->from('/admin/data-mobil/create')->post('/admin/data-mobil', [
            'merk' => 'Merek Tidak Terdaftar',
            'nama' => 'Mobil Tidak Valid',
            'jenis' => 'Pickup',
            'transmisi' => 'CVT',
            'jenis_bahan_bakar' => 'Bensin',
            'tahun_pembuatan' => 1899,
            'nominal_denda' => -1,
            'status' => 'Tersedia',
            'harga' => 100000,
            'plat' => 'B 8888 XXX',
            'spesifikasi' => 'Spesifikasi mobil',
            'fotos' => [UploadedFile::fake()->image('mobil.jpg')],
        ])->assertSessionHasErrors([
            'merk',
            'jenis',
            'transmisi',
            'jenis_bahan_bakar',
            'tahun_pembuatan',
            'nominal_denda',
        ]);

        $this->from('/admin/data-mobil/create')->post('/admin/data-mobil', [
            'merk' => 'Toyota',
            'nama' => 'Mobil Tahun Terlalu Baru',
            'jenis' => 'MPV',
            'transmisi' => 'Otomatis',
            'jenis_bahan_bakar' => 'Pertalite',
            'tahun_pembuatan' => now()->year + 2,
            'nominal_denda' => 0,
            'status' => 'Tersedia',
            'harga' => 100000,
            'plat' => 'B 8889 XXX',
            'spesifikasi' => 'Spesifikasi mobil',
            'fotos' => [UploadedFile::fake()->image('mobil.jpg')],
        ])->assertSessionHasErrors(['tahun_pembuatan']);

        $this->assertSame(0, Car::count());
    }

    public function test_edit_mobil_mempertahankan_merk_lama_di_luar_config(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['merk' => 'Merek Lama']);

        $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil))
            ->assertRedirect('/admin/data-mobil')
            ->assertSessionDoesntHaveErrors('merk');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'merk' => 'Merek Lama',
        ]);
    }

    public function test_edit_mobil_menolak_merk_baru_di_luar_config(): void
    {
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['merk' => 'Toyota']);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'merk' => 'Merek Tidak Terdaftar',
        ]))->assertSessionHasErrors(['merk']);
    }

    public function test_edit_status_nonaktif_memindahkan_jadwal_ke_hari_setelah_pemesanan_terakhir(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => 'Tersedia']);
        Rental::factory()->for($mobil, 'mobil')->create([
            'status' => RentalStatus::MenungguVerifikasi,
            'start_date' => '2026-12-02 00:00:00',
            'end_date' => '2026-12-05 23:59:59',
            'expires_at' => null,
        ]);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'status' => 'Nonaktif',
            'nonaktif_at' => '2026-12-02',
        ]))
            ->assertRedirect('/admin/data-mobil')
            ->assertSessionHas('success', 'Car dijadwalkan nonaktif mulai 06 December 2026.');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => 'Tersedia',
            'nonaktif_at' => '2026-12-06 00:00:00',
        ]);
    }

    public function test_edit_status_nonaktif_tanpa_pemesanan_memakai_tanggal_pilihan_admin(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => 'Tersedia']);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'status' => 'Nonaktif',
            'nonaktif_at' => '2026-12-10',
        ]))
            ->assertRedirect('/admin/data-mobil')
            ->assertSessionHas('success', 'Car dijadwalkan nonaktif mulai 10 December 2026.');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => 'Tersedia',
            'nonaktif_at' => '2026-12-10 00:00:00',
        ]);
    }

    public function test_edit_status_nonaktif_hari_ini_langsung_menonaktifkan_mobil(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => 'Tersedia']);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'status' => 'Nonaktif',
            'nonaktif_at' => '2026-12-01',
        ]))
            ->assertRedirect('/admin/data-mobil')
            ->assertSessionHas('success', 'Car dinonaktifkan mulai hari ini.');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => 'Nonaktif',
            'nonaktif_at' => '2026-12-01 00:00:00',
        ]);
    }

    public function test_edit_status_lain_membatalkan_jadwal_nonaktif(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create([
            'status' => 'Tersedia',
            'nonaktif_at' => '2026-12-10 00:00:00',
        ]);

        $this->put(route('admin.data-mobil.update', $mobil), $this->payloadCar($mobil))
            ->assertRedirect('/admin/data-mobil');

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => 'Tersedia',
            'nonaktif_at' => null,
        ]);
    }

    public function test_edit_status_nonaktif_tanpa_tanggal_ditolak(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => 'Tersedia']);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'status' => 'Nonaktif',
        ]))
            ->assertSessionHasErrors(['nonaktif_at']);

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => 'Tersedia',
            'nonaktif_at' => null,
        ]);
    }

    public function test_edit_status_nonaktif_dengan_tanggal_lalu_ditolak(): void
    {
        $this->travelTo('2026-12-01 09:00:00');
        $this->authenticateAsAdmin();

        $mobil = Car::factory()->create(['status' => 'Tersedia']);

        $this->put(route('admin.data-mobil.update', $mobil), array_merge($this->payloadCar($mobil), [
            'status' => 'Nonaktif',
            'nonaktif_at' => '2026-11-30',
        ]))
            ->assertSessionHasErrors(['nonaktif_at']);

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => 'Tersedia',
            'nonaktif_at' => null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadCar(Car $mobil): array
    {
        return [
            'merk' => $mobil->merk,
            'nama' => $mobil->nama_mobil,
            'jenis' => $mobil->jenis,
            'transmisi' => 'Otomatis',
            'jenis_bahan_bakar' => 'Pertalite',
            'tahun_pembuatan' => 2020,
            'nominal_denda' => 50000,
            'kapasitas_penumpang' => config('car.kapasitas_penumpang.'.$mobil->jenis, 7),
            'status' => 'Tersedia',
            'harga' => $mobil->harga_sewa,
            'plat' => $mobil->nomor_polisi,
            'spesifikasi' => $mobil->spesifikasi,
        ];
    }

    private function authenticateAsAdmin(): void
    {
        $this->actingAs(Account::factory()->admin()->create());
    }
}
