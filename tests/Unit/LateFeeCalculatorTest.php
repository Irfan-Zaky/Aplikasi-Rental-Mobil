<?php

namespace Tests\Unit;

use App\Services\Payment\LateFeeCalculator;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class LateFeeCalculatorTest extends TestCase
{
    public function test_mengembalikan_nol_saat_belum_terlambat_atau_tarif_tidak_positif(): void
    {
        $calculator = new LateFeeCalculator;
        $endDate = Carbon::parse('2026-11-24 10:00:00');

        $this->assertSame(0, $calculator->hitung($endDate, 25000, $endDate->copy()));
        $this->assertSame(0, $calculator->hitung($endDate, 25000, $endDate->copy()->subMinute()));
        $this->assertSame(0, $calculator->hitung($endDate, 0, $endDate->copy()->addHour()));
        $this->assertSame(0, $calculator->hitung($endDate, -1000, $endDate->copy()->addHour()));
    }

    public function test_menghitung_denda_dibulatkan_ke_atas_per_jam_dengan_minimal_satu_jam(): void
    {
        $calculator = new LateFeeCalculator;
        $endDate = Carbon::parse('2026-11-24 10:00:00');

        $this->assertSame(25000, $calculator->hitung($endDate, 25000, $endDate->copy()->addSecond()));
        $this->assertSame(25000, $calculator->hitung($endDate, 25000, $endDate->copy()->addMinutes(60)));
        $this->assertSame(50000, $calculator->hitung($endDate, 25000, $endDate->copy()->addMinute()->addHour()));
    }
}
