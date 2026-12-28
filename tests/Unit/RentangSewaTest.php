<?php

namespace Tests\Unit;

use App\Services\Rental\RentangSewa;
use Carbon\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class RentangSewaTest extends TestCase
{
    public function test_menghitung_rentang_satu_hari_dengan_jam_mulai(): void
    {
        $rentang = (new RentangSewa)->hitung('2026-12-28', '10:00', '2026-12-28');

        $this->assertSame(1, $rentang['duration']);
        $this->assertTrue($rentang['start']->equalTo(Carbon::parse('2026-12-28 10:00:00')));
        $this->assertTrue($rentang['end']->equalTo(Carbon::parse('2026-12-29 10:00:00')));
    }

    public function test_menghitung_rentang_tiga_hari_menggunakan_24_jam_per_hari(): void
    {
        $rentang = (new RentangSewa)->hitung('2026-10-12', '10:00', '2026-10-14');

        $this->assertSame(3, $rentang['duration']);
        $this->assertTrue($rentang['start']->equalTo(Carbon::parse('2026-10-12 10:00:00')));
        $this->assertTrue($rentang['end']->equalTo(Carbon::parse('2026-10-15 10:00:00')));
    }

    public function test_menolak_tanggal_selesai_sebelum_tanggal_mulai(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new RentangSewa)->hitung('2026-10-14', '10:00', '2026-10-12');
    }
}
