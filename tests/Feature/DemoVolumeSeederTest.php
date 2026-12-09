<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Database\Seeders\DemoVolumeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Data demo "banyak" untuk kalender, pencarian, dan filter (PR 3, tahap 4). */
class DemoVolumeSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->freezeTime();
        $this->seed();
        $this->seed(DemoVolumeSeeder::class);
    }

    public function test_volume_ruang_unit_tipe_dan_peminjam(): void
    {
        $this->assertGreaterThanOrEqual(30, Room::count());
        $this->assertSame(3, Room::distinct()->count('academic_unit_id'));
        $this->assertEqualsCanonicalizing(['laboratory', 'classroom'], Room::distinct()->pluck('type')->all());
        $this->assertTrue(Room::where('status', 'maintenance')->where('code', 'like', 'FIF-%')->exists());
        $this->assertSame(10, User::where('role', User::ROLE_BORROWER)->count());
    }

    public function test_booking_tersebar_tiga_bulan_dengan_semua_status(): void
    {
        $volumeRooms = Room::whereIn('code', array_keys(DemoVolumeSeeder::ROOMS))->pluck('id');
        $bookings = Booking::whereIn('room_id', $volumeRooms)->get();

        $this->assertGreaterThanOrEqual(200, $bookings->count());
        $this->assertSame(3, $bookings->map(fn (Booking $b) => $b->start_time->format('Y-m'))->unique()->count());
        $this->assertEqualsCanonicalizing(array_keys(Booking::STATUS_LABELS), $bookings->pluck('status')->unique()->values()->all());

        foreach ($bookings as $booking) {
            $this->assertLessThanOrEqual($booking->room->getCapacity(), $booking->participant_count);
            if ($booking->getStatus() === Booking::STATUS_PENDING || $booking->getStatus() === Booking::STATUS_APPROVED) {
                $this->assertTrue($booking->start_time->isFuture(), "Booking {$booking->id} {$booking->status} di masa lalu");
            }
            if (in_array($booking->getStatus(), [Booking::STATUS_APPROVED, Booking::STATUS_CHECKED_IN], true)) {
                $this->assertFalse($booking->hasScheduleConflict(), "Booking {$booking->id} bentrok");
            }
        }
    }

    public function test_jadwal_kuliah_berulang_mingguan(): void
    {
        $perCourse = Schedule::whereIn('room_id', Room::whereIn('code', array_keys(DemoVolumeSeeder::ROOMS))->pluck('id'))
            ->get()
            ->groupBy('title');

        $this->assertCount(8, $perCourse);
        foreach ($perCourse as $title => $schedules) {
            $this->assertGreaterThanOrEqual(20, $schedules->count(), $title);
            $this->assertSame(2, $schedules->map(fn (Schedule $s) => $s->start_time->dayOfWeekIso)->unique()->count(), $title);
        }
    }

    public function test_aman_dijalankan_berulang(): void
    {
        $counts = fn () => [Room::count(), Booking::count(), Schedule::count(), User::count()];
        $before = $counts();

        $this->seed(DemoVolumeSeeder::class);

        $this->assertSame($before, $counts());
    }
}
