<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingStatusSweeper;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** B4: setelah waktu berlalu (sweep otomatis saat request), semua halaman membaca status yang sama. */
class StatusConsistencyTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private User $owner;
    private User $labHead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-11 08:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $this->room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'R1', 'type' => 'laboratory', 'name' => 'Ruang R1',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->owner = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $this->labHead = User::factory()->create(['role' => User::ROLE_LAB_HEAD]);
    }

    private function booking(string $status, string $start, string $end, string $purpose, array $extra = []): Booking
    {
        return Booking::create($extra + [
            'room_id' => $this->room->id, 'user_id' => $this->owner->id, 'requester_name' => $this->owner->name,
            'purpose' => $purpose, 'participant_count' => 10, 'status' => $status, 'start_time' => $start, 'end_time' => $end,
        ]);
    }

    public function test_ghost_auto_check_out_dan_pending_kedaluwarsa_konsisten_di_semua_halaman(): void
    {
        $ghost = $this->booking(Booking::STATUS_APPROVED, '2026-11-11 08:30', '2026-11-11 09:30', 'Booking ghost');
        $used = $this->booking(Booking::STATUS_CHECKED_IN, '2026-11-11 07:00', '2026-11-11 08:20', 'Booking lupa check-out', ['checked_in_at' => '2026-11-11 07:02']);
        $expired = $this->booking(Booking::STATUS_PENDING, '2026-11-11 08:40', '2026-11-11 10:00', 'Pengajuan telat diproses');

        // 08.10: ruang sedang dipakai & ada booking dekat -> belum ada transisi.
        $this->actingAs($this->owner)->get(route('rooms.index'))->assertViewHas('liveStatuses', [$this->room->id => Room::LIVE_OCCUPIED]);

        // 08.50: lewat end_time (08.20), lewat toleransi ghost (08.45), lewat mulai pengajuan pending (08.40).
        $this->travelTo(CarbonImmutable::parse('2026-11-11 08:50', 'Asia/Jakarta'));
        $this->get(route('bookings.mine'))->assertOk();

        $this->assertSame(Booking::STATUS_NO_SHOW, $ghost->fresh()->getStatus());
        $this->assertSame(Booking::STATUS_COMPLETED, $used->fresh()->getStatus());
        $this->assertSame('2026-11-11 08:20:00', $used->fresh()->checked_out_at->format('Y-m-d H:i:s'));
        $this->assertSame(Booking::STATUS_REJECTED, $expired->fresh()->getStatus());

        // Peminjaman Saya & detail
        $this->get(route('bookings.mine'))
            ->assertSee('data-status="no_show"', false)
            ->assertSee('data-status="completed"', false)
            ->assertSee('data-status="rejected"', false)
            ->assertDontSee('data-status="pending"', false)
            ->assertDontSee('data-status="checked_in"', false);
        $this->get(route('bookings.show', $used))->assertSee('Check-out otomatis');
        $this->get(route('bookings.show', $expired))->assertSee(BookingStatusSweeper::EXPIRED_REASON);

        // Status live ruang (Jelajahi Ruangan & detail ruang): tidak lagi "sedang digunakan" / "dipesan".
        $this->get(route('rooms.index'))->assertViewHas('liveStatuses', [$this->room->id => Room::LIVE_AVAILABLE]);
        $this->assertSame(Room::LIVE_AVAILABLE, $this->room->fresh()->getLiveStatus());

        // Kalender: completed dihitung disetujui; ghost & pending kedaluwarsa tidak.
        $cell = collect($this->get(route('schedules.index', ['month' => '2026-11', 'room_id' => $this->room->id]))->viewData('calendar')['weeks'])
            ->flatten(1)->first(fn ($c) => $c['date']->toDateString() === '2026-11-11');
        $this->assertSame(['approved' => 1, 'pending' => 0], $cell['counts']);

        // Kelola Peminjaman & dashboard utilisasi (pengelola).
        $this->actingAs($this->labHead)->get(route('bookings.index'))
            ->assertDontSee('action="' . route('bookings.approve', $expired) . '"', false);
        $room = collect($this->getJson(route('dashboard.utilization', ['start' => '2026-11-09', 'end' => '2026-11-15']))->json('rooms'))
            ->firstWhere('room_code', 'R1');
        $this->assertSame(1, $room['ghost_bookings']);
        $this->assertSame(2, $room['approved_bookings']); // no_show + completed
        $this->assertSame(Room::LIVE_AVAILABLE, $room['live_status']);
    }
}
