<?php

namespace Tests\Feature;

use App\Enums\CarStatus;
use App\Enums\RentalStatus;
use App\Models\Account;
use App\Models\BookingHistory;
use App\Models\Car;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SerahTerimaTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{RentalStatus}>
     */
    public static function statusTidakBolehSerahTerima(): array
    {
        return [
            'menunggu pembayaran' => [RentalStatus::MenungguPembayaran],
            'menunggu verifikasi' => [RentalStatus::MenungguVerifikasi],
            'selesai' => [RentalStatus::Selesai],
            'dibatalkan' => [RentalStatus::Dibatalkan],
        ];
    }

    public function test_admin_mencatat_serah_terima_tanpa_mengubah_status_rental_dan_mobil(): void
    {
        $this->travelTo('2026-12-11 10:00:00');

        $admin = Account::factory()->admin()->create();
        $customer = Account::factory()->create();
        $mobil = Car::factory()->create(['status' => CarStatus::Disewa->value]);
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'car_id' => $mobil->car_id,
            'status' => RentalStatus::Berjalan,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.transaksi.serah-terima', $rental))
            ->assertRedirect()
            ->assertSessionHas('success', 'Serah terima unit berhasil dicatat.');

        $this->assertDatabaseHas('booking_history', [
            'rental_id' => $rental->rental_id,
            'sequence_no' => 1,
            'status' => RentalStatus::Berjalan->value,
            'changed_by' => $admin->account_id,
            'note' => 'Unit diserahkan ke customer',
            'changed_at' => '2026-12-11 10:00:00',
        ]);

        $this->assertDatabaseHas('rental', [
            'rental_id' => $rental->rental_id,
            'status' => RentalStatus::Berjalan->value,
        ]);

        $this->assertDatabaseHas('car', [
            'car_id' => $mobil->car_id,
            'status' => CarStatus::Disewa->value,
        ]);
    }

    public function test_admin_mencatat_serah_terima_saat_status_pembayaran_berhasil(): void
    {
        $admin = Account::factory()->admin()->create();
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create([
            'account_id' => $customer->account_id,
            'status' => RentalStatus::PembayaranBerhasil,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.transaksi.serah-terima', $rental))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('booking_history', [
            'rental_id' => $rental->rental_id,
            'sequence_no' => 1,
            'status' => RentalStatus::PembayaranBerhasil->value,
            'changed_by' => $admin->account_id,
            'note' => 'Unit diserahkan ke customer',
        ]);

        $this->assertDatabaseHas('rental', [
            'rental_id' => $rental->rental_id,
            'status' => RentalStatus::PembayaranBerhasil->value,
        ]);
    }

    #[DataProvider('statusTidakBolehSerahTerima')]
    public function test_serah_terima_ditolak_untuk_status_yang_tidak_diizinkan(RentalStatus $status): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create(['status' => $status]);

        $this->actingAs($admin)
            ->post(route('admin.transaksi.serah-terima', $rental))
            ->assertConflict();

        $this->assertDatabaseCount('booking_history', 0);
        $this->assertDatabaseHas('rental', [
            'rental_id' => $rental->rental_id,
            'status' => $status->value,
        ]);
    }

    public function test_serah_terima_kedua_ditolak_tanpa_menambah_baris_ganda(): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create(['status' => RentalStatus::Berjalan]);
        BookingHistory::factory()->for($rental, 'rental')->create([
            'sequence_no' => 1,
            'status' => RentalStatus::Berjalan,
            'note' => 'Unit diserahkan ke customer',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.transaksi.serah-terima', $rental))
            ->assertConflict();

        $this->assertDatabaseCount('booking_history', 1);
    }

    public function test_hanya_admin_yang_dapat_mencatat_serah_terima(): void
    {
        $customer = Account::factory()->create();
        $rental = Rental::factory()->create(['status' => RentalStatus::Berjalan]);

        $this->post(route('admin.transaksi.serah-terima', $rental))
            ->assertRedirect(route('login'));

        $this->actingAs($customer)
            ->post(route('admin.transaksi.serah-terima', $rental))
            ->assertForbidden();

        $this->assertDatabaseCount('booking_history', 0);
    }

    public function test_tombol_serah_terima_tampil_untuk_status_yang_diizinkan(): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create(['status' => RentalStatus::Berjalan]);

        $this->actingAs($admin)
            ->get(route('admin.transaksi.show', $rental))
            ->assertOk()
            ->assertSee('Serah Terima Unit')
            ->assertSee(route('admin.transaksi.serah-terima', $rental), false);
    }

    #[DataProvider('statusTidakBolehSerahTerima')]
    public function test_tombol_serah_terima_tidak_tampil_untuk_status_yang_tidak_diizinkan(RentalStatus $status): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create(['status' => $status]);

        $this->actingAs($admin)
            ->get(route('admin.transaksi.show', $rental))
            ->assertOk()
            ->assertDontSee(route('admin.transaksi.serah-terima', $rental), false);
    }

    public function test_tombol_serah_terima_tidak_tampil_setelah_tercatat(): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create(['status' => RentalStatus::Berjalan]);
        BookingHistory::factory()->for($rental, 'rental')->create([
            'sequence_no' => 1,
            'status' => RentalStatus::Berjalan,
            'note' => 'Unit diserahkan ke customer',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.transaksi.show', $rental))
            ->assertOk()
            ->assertDontSee(route('admin.transaksi.serah-terima', $rental), false);
    }

    public function test_serah_terima_menggunakan_sequence_no_berikutnya(): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create(['status' => RentalStatus::Berjalan]);
        BookingHistory::factory()->for($rental, 'rental')->create([
            'sequence_no' => 1,
            'status' => RentalStatus::PembayaranBerhasil,
            'note' => 'Pembayaran dikonfirmasi admin',
        ]);
        BookingHistory::factory()->for($rental, 'rental')->create([
            'sequence_no' => 2,
            'status' => RentalStatus::Berjalan,
            'note' => 'Sewa dimulai otomatis',
        ]);

        $this->actingAs($admin)
            ->post(route('admin.transaksi.serah-terima', $rental))
            ->assertRedirect();

        $this->assertDatabaseHas('booking_history', [
            'rental_id' => $rental->rental_id,
            'sequence_no' => 3,
            'status' => RentalStatus::Berjalan->value,
            'note' => 'Unit diserahkan ke customer',
        ]);
    }

    public function test_riwayat_serah_terima_tampil_di_detail_transaksi(): void
    {
        $admin = Account::factory()->admin()->create();
        $rental = Rental::factory()->create(['status' => RentalStatus::Berjalan]);

        $this->actingAs($admin)
            ->post(route('admin.transaksi.serah-terima', $rental))
            ->assertRedirect();

        $this->get(route('admin.transaksi.show', $rental))
            ->assertOk()
            ->assertSee('Riwayat Status')
            ->assertSee('Unit diserahkan ke customer');
    }
}
