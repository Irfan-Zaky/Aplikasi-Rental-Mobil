<?php

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\RentalStatus;
use App\Models\Account;
use App\Models\BookingHistory;
use App\Models\Payment;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * @return array{customer: Account, rental: Rental, payment: Payment}
 */
function fixturePembayaranKedaluwarsa(
    PaymentMethod $metode,
    PaymentStatus $status = PaymentStatus::MenungguPembayaran,
    RentalStatus $statusRental = RentalStatus::MenungguPembayaran,
    ?DateTimeInterface $expiresAt = null,
): array {
    $customer = Account::factory()->create();

    $rental = Rental::factory()->create([
        'account_id' => $customer->account_id,
        'status' => $statusRental,
    ]);

    BookingHistory::factory()->for($rental, 'rental')->create([
        'sequence_no' => 1,
        'status' => $statusRental,
    ]);

    $payment = Payment::factory()->for($rental, 'rental')->create([
        'type' => PaymentType::Sewa,
        'method' => $metode,
        'status' => $status,
        'expires_at' => $expiresAt ?? now()->subMinute(),
    ]);

    return ['customer' => $customer, 'rental' => $rental, 'payment' => $payment];
}

it('membatalkan rental saat status pembayaran diperiksa setelah kedaluwarsa', function (PaymentMethod $metode) {
    $this->travelTo('2026-12-01 10:00:00');

    $fixture = fixturePembayaranKedaluwarsa($metode);

    $this->actingAs($fixture['customer'])
        ->getJson(route('customer.pembayaran.status', ['id' => $fixture['rental']->rental_id]))
        ->assertOk()
        ->assertJson([
            'status' => 'Kadaluarsa',
            'paid' => false,
            'expired' => true,
            'redirect_url' => route('customer.beranda'),
        ]);

    expect($fixture['rental']->fresh()->status)->toBe(RentalStatus::Dibatalkan)
        ->and($fixture['rental']->fresh()->cancelled_at)->not->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::Kadaluarsa);

    $this->assertDatabaseHas('booking_history', [
        'rental_id' => $fixture['rental']->rental_id,
        'sequence_no' => 2,
        'status' => RentalStatus::Dibatalkan->value,
        'note' => 'Dibatalkan otomatis: batas pembayaran terlewat',
    ]);
})->with([
    'QRIS' => [PaymentMethod::QRIS],
    'Tunai' => [PaymentMethod::Tunai],
]);

it('tidak membatalkan pembayaran yang belum melewati batas waktu', function () {
    $this->travelTo('2026-12-01 10:00:00');

    $fixture = fixturePembayaranKedaluwarsa(
        PaymentMethod::Tunai,
        expiresAt: now()->addMinute(),
    );

    $this->actingAs($fixture['customer'])
        ->getJson(route('customer.pembayaran.status', ['id' => $fixture['rental']->rental_id]))
        ->assertOk()
        ->assertJson([
            'status' => 'Menunggu Pembayaran',
            'paid' => false,
            'expired' => false,
        ]);

    expect($fixture['rental']->fresh()->status)->toBe(RentalStatus::MenungguPembayaran)
        ->and($fixture['rental']->fresh()->cancelled_at)->toBeNull()
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::MenungguPembayaran);
});

it('tidak membatalkan pembayaran yang sudah menunggu konfirmasi', function () {
    $this->travelTo('2026-12-01 10:00:00');

    $fixture = fixturePembayaranKedaluwarsa(
        PaymentMethod::QRIS,
        status: PaymentStatus::MenungguKonfirmasi,
        statusRental: RentalStatus::MenungguVerifikasi,
    );

    $this->actingAs($fixture['customer'])
        ->getJson(route('customer.pembayaran.status', ['id' => $fixture['rental']->rental_id]))
        ->assertOk()
        ->assertJson([
            'status' => 'Menunggu Konfirmasi',
            'paid' => true,
            'expired' => false,
        ]);

    expect($fixture['rental']->fresh()->status)->toBe(RentalStatus::MenungguVerifikasi)
        ->and($fixture['payment']->fresh()->status)->toBe(PaymentStatus::MenungguKonfirmasi);
});

it('mengarahkan ke dashboard dengan pesan gagal saat halaman pembayaran dibuka setelah kedaluwarsa', function (PaymentMethod $metode) {
    Http::preventStrayRequests();
    $this->travelTo('2026-12-01 10:00:00');

    $fixture = fixturePembayaranKedaluwarsa($metode);

    $this->actingAs($fixture['customer'])
        ->withSession(['pemesanan_terakhir' => $fixture['rental']->rental_id])
        ->get(route($metode === PaymentMethod::QRIS
            ? 'customer.pembayaran-qris'
            : 'customer.pembayaran-tunai'))
        ->assertRedirect(route('customer.beranda'))
        ->assertSessionHas('error');

    expect($fixture['rental']->fresh()->status)->toBe(RentalStatus::Dibatalkan);
})->with([
    'QRIS' => [PaymentMethod::QRIS],
    'Tunai' => [PaymentMethod::Tunai],
]);

it('mengarahkan ke dashboard saat pilihan pembayaran dibuka setelah kedaluwarsa', function () {
    $this->travelTo('2026-12-01 10:00:00');

    $fixture = fixturePembayaranKedaluwarsa(PaymentMethod::Tunai);

    $this->actingAs($fixture['customer'])
        ->withSession(['pemesanan_terakhir' => $fixture['rental']->rental_id])
        ->get(route('customer.pilihan-pembayaran'))
        ->assertRedirect(route('customer.beranda'))
        ->assertSessionHas('error');
});

it('menampilkan pesan pembayaran gagal di dashboard customer', function () {
    $customer = Account::factory()->create();

    $this->actingAs($customer)
        ->withSession(['error' => 'Pembayaran gagal: batas waktu pembayaran habis. Pesanan dibatalkan otomatis.'])
        ->get(route('customer.beranda'))
        ->assertOk()
        ->assertSee('Pembayaran gagal: batas waktu pembayaran habis. Pesanan dibatalkan otomatis.');
});

it('memakai batas waktu dari konfigurasi dan menyiapkan alert gagal di halaman tunai', function () {
    $this->travelTo('2026-12-01 10:00:00');
    config(['rental.cash_ttl_minutes' => 1]);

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
        ->assertSee('Batas waktu')
        ->assertSee('1 menit')
        ->assertSee('id="tunai-pending"', false)
        ->assertSee('id="pembayaran-gagal"', false)
        ->assertSee(route('customer.pembayaran.status', ['id' => $rental->rental_id]));

    expect($rental->payments()->firstOrFail()->expires_at->toDateTimeString())
        ->toBe('2026-12-01 10:01:00');
});
