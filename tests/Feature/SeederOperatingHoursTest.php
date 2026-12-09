<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Schedule;
use App\Support\OperatingHours;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoVolumeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * B3: semua seeder demo (DatabaseSeeder + DemoCampusSeeder + DemoVolumeSeeder) menghasilkan booking & jadwal yang pas
 * slot 30 menit, dalam jam & hari operasional, dan statusnya konsisten dengan waktunya — dijalankan kapan pun.
 */
class SeederOperatingHoursTest extends TestCase
{
    use RefreshDatabase;

    public static function waktuSeeding(): array
    {
        return [
            'Sabtu 20.50' => ['2026-12-12 20:50:00'],
            'Minggu 10.00' => ['2026-12-13 10:00:00'],
            'Senin 05.00' => ['2026-12-14 05:00:00'],
            'Senin 10.07' => ['2026-12-14 10:07:00'],
            'Jumat 20.40' => ['2026-12-18 20:40:00'],
        ];
    }

    #[DataProvider('waktuSeeding')]
    public function test_data_demo_pas_slot_dalam_jam_operasional_dan_status_konsisten(string $at): void
    {
        $now = CarbonImmutable::parse($at, 'Asia/Jakarta');
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);

        $this->seed();
        $this->seed(DemoVolumeSeeder::class);

        $this->assertGreaterThan(0, Booking::count());
        $this->assertGreaterThan(0, Schedule::count());

        foreach (Schedule::all() as $schedule) {
            $this->assertFitsSlots($schedule->start_time, $schedule->end_time, "jadwal #{$schedule->id} {$schedule->title}");
        }

        foreach (Booking::all() as $booking) {
            $label = "booking #{$booking->id} {$booking->purpose} ({$booking->status}) {$booking->start_time}–{$booking->end_time}";
            $this->assertFitsSlots($booking->start_time, $booking->end_time, $label);
            $this->assertStatusConsistent($booking, $now, $label);
        }

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    public function test_booking_jendela_check_in_dan_sedang_dipakai_ada_di_jam_operasional(): void
    {
        $now = CarbonImmutable::parse('2026-12-14 10:07:00', 'Asia/Jakarta'); // Senin
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
        $this->seed();

        $window = Booking::where('purpose', 'Kerja kelompok tugas besar PAD')->where('status', Booking::STATUS_APPROVED)
            ->where('start_time', '<=', $now->addMinutes(Booking::CHECK_IN_OPENS_BEFORE_MINUTES))->firstOrFail();
        $this->assertSame('2026-12-14 10:00', $window->start_time->format('Y-m-d H:i')); // 10.07 < 10.15: slot saat ini
        $this->assertSame('2026-12-14 12:00', $window->end_time->format('Y-m-d H:i'));

        $inUse = Booking::where('purpose', 'Asistensi praktikum Basis Data')->firstOrFail();
        $this->assertSame([Booking::STATUS_CHECKED_IN, '10:00', '10:05'], [$inUse->status, $inUse->start_time->format('H:i'), $inUse->checked_in_at->format('H:i')]);

        // "Besok" dari Sabtu = Senin (Minggu libur).
        Carbon::setTestNow(CarbonImmutable::parse('2026-12-12 20:50:00', 'Asia/Jakarta'));
        $this->assertSame('2026-12-14', OperatingHours::nextOperatingDay(now())->toDateString());
        $this->assertSame('2026-12-12', OperatingHours::previousOperatingDay(CarbonImmutable::parse('2026-12-14'))->toDateString());

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    public function test_di_luar_jam_operasional_booking_berbasis_sekarang_dilewati(): void
    {
        $now = CarbonImmutable::parse('2026-12-13 10:00:00', 'Asia/Jakarta'); // Minggu
        Carbon::setTestNow($now);
        CarbonImmutable::setTestNow($now);
        $this->seed();

        $this->assertSame(0, Booking::where('status', Booking::STATUS_CHECKED_IN)->count());
        $this->assertSame(0, Booking::where('purpose', 'Kerja kelompok tugas besar PAD')
            ->whereBetween('start_time', [$now->subMinutes(15), $now->addMinutes(15)])->count());

        Carbon::setTestNow();
        CarbonImmutable::setTestNow();
    }

    private function assertFitsSlots($start, $end, string $label): void
    {
        $this->assertTrue(OperatingHours::isOnSlotBoundary($start) && OperatingHours::isOnSlotBoundary($end), "Tidak pas slot: {$label}");
        $this->assertNotSame(7, $start->dayOfWeekIso, "Hari Minggu: {$label}");
        $this->assertTrue($end->gt($start), "Selesai tidak setelah mulai: {$label}");
        $this->assertTrue(OperatingHours::isWithin($start, $end), "Di luar jam operasional: {$label}");
    }

    private function assertStatusConsistent(Booking $booking, CarbonImmutable $now, string $label): void
    {
        $start = $booking->start_time;
        $end = $booking->end_time;

        match ($booking->status) {
            Booking::STATUS_PENDING => $this->assertTrue($start->gt($now), "Pending sudah mulai: {$label}"),
            // Disetujui: belum mulai, atau masih dalam jendela check-in (belum melewati toleransi ghost).
            Booking::STATUS_APPROVED => $this->assertTrue($start->gt($now->subMinutes(Booking::GHOST_TOLERANCE_MINUTES)), "Approved melewati batas check-in: {$label}"),
            Booking::STATUS_CHECKED_IN => $this->assertTrue($start->lte($now) && $end->gt($now) && $booking->checked_in_at->lte($now), "Checked-in di luar waktunya: {$label}"),
            Booking::STATUS_COMPLETED => $this->assertTrue($end->lte($now) && $booking->checked_out_at !== null && $booking->checked_out_at->lte($now), "Completed belum selesai: {$label}"),
            Booking::STATUS_NO_SHOW => $this->assertTrue($start->addMinutes(Booking::GHOST_TOLERANCE_MINUTES)->lt($now), "No-show sebelum batas check-in: {$label}"),
            default => $this->assertContains($booking->status, [Booking::STATUS_REJECTED, Booking::STATUS_CANCELLED], $label),
        };
    }
}
