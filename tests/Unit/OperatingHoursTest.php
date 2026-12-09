<?php

namespace Tests\Unit;

use App\Support\OperatingHours;
use App\Support\Utilization\UtilizationNotes;
use App\Support\Utilization\UtilizationPeriod;
use Carbon\CarbonImmutable;
use Tests\TestCase;

/**
 * R0: jam operasional satu sumber (config/campus.php): 06.00–21.00, Senin–Sabtu, slot 30 menit.
 */
class OperatingHoursTest extends TestCase
{
    public function test_jam_tersedia_satu_minggu_90_jam_dan_minggu_tidak_dihitung(): void
    {
        // Senin 7 – Minggu 13 Desember 2026.
        $week = new UtilizationPeriod(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-13'));

        $this->assertSame(90.0, $week->availableHours()); // 6 hari x 15 jam
        $this->assertCount(6, $week->workingDays());
        $this->assertNotContains(7, array_map(fn ($day) => $day->dayOfWeekIso, $week->workingDays()));

        $sunday = new UtilizationPeriod(CarbonImmutable::parse('2026-12-13'), CarbonImmutable::parse('2026-12-13'));
        $this->assertSame(0.0, $sunday->availableHours());

        $saturday = new UtilizationPeriod(CarbonImmutable::parse('2026-12-12'), CarbonImmutable::parse('2026-12-12'));
        $this->assertSame(15.0, $saturday->availableHours());
    }

    public function test_jam_operasional_mengikuti_config(): void
    {
        $day = new UtilizationPeriod(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-07'));

        // 05.00–07.00 hanya 06.00–07.00 yang masuk; 20.00–22.00 hanya 20.00–21.00.
        $this->assertSame(1.0, $day->operatingHoursWithin(CarbonImmutable::parse('2026-12-07 05:00'), CarbonImmutable::parse('2026-12-07 07:00')));
        $this->assertSame(1.0, $day->operatingHoursWithin(CarbonImmutable::parse('2026-12-07 20:00'), CarbonImmutable::parse('2026-12-07 22:00')));

        config(['campus.opening_time' => '07:00', 'campus.closing_time' => '17:00', 'campus.operating_days' => [1, 2, 3, 4, 5]]);
        $week = new UtilizationPeriod(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-13'));
        $this->assertSame(50.0, $week->availableHours());
    }

    public function test_slot_jam_dibuat_dari_config(): void
    {
        $starts = OperatingHours::startSlots();
        $ends = OperatingHours::endSlots();

        $this->assertSame('06:00', $starts[0]);
        $this->assertSame('20:30', end($starts));
        $this->assertCount(30, $starts);
        $this->assertSame('06:30', $ends[0]);
        $this->assertSame('21:00', end($ends));
        $this->assertSame('06.00–21.00', OperatingHours::label());
        $this->assertSame('Senin–Sabtu', OperatingHours::daysLabel());
        $this->assertSame('Minggu', OperatingHours::closedDaysLabel());

        $this->assertTrue(OperatingHours::isOnSlotBoundary(CarbonImmutable::parse('2026-12-07 08:30:00')));
        $this->assertFalse(OperatingHours::isOnSlotBoundary(CarbonImmutable::parse('2026-12-07 08:15:00')));
        $this->assertTrue(OperatingHours::isWithin(CarbonImmutable::parse('2026-12-12 06:00'), CarbonImmutable::parse('2026-12-12 21:00')));
        $this->assertFalse(OperatingHours::isWithin(CarbonImmutable::parse('2026-12-13 08:00'), CarbonImmutable::parse('2026-12-13 10:00')));
        $this->assertFalse(OperatingHours::isWithin(CarbonImmutable::parse('2026-12-07 05:30'), CarbonImmutable::parse('2026-12-07 07:00')));
    }

    public function test_teks_metodologi_memakai_jam_operasional_config(): void
    {
        $this->assertStringContainsString('06.00–21.00, Senin–Sabtu (Minggu libur)', UtilizationNotes::methodology()[0]);
    }
}
