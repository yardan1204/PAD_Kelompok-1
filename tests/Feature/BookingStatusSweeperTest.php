<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingStatusSweeper;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Transisi status otomatis (B3/B4): ghost, auto check-out, pending kedaluwarsa, command, middleware. */
class BookingStatusSweeperTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private User $owner;
    private BookingStatusSweeper $sweeper;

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
        $this->sweeper = app(BookingStatusSweeper::class);
    }

    private function booking(string $status, string $start, string $end, array $extra = []): Booking
    {
        return Booking::create($extra + [
            'room_id' => $this->room->id, 'user_id' => $this->owner->id, 'requester_name' => $this->owner->name,
            'purpose' => 'Kegiatan', 'participant_count' => 5, 'status' => $status,
            'start_time' => $start, 'end_time' => $end,
        ]);
    }

    private function at(string $time): CarbonImmutable
    {
        return CarbonImmutable::parse("2026-11-11 {$time}", 'Asia/Jakarta');
    }

    public function test_ghost_tepat_di_menit_ke_15_belum_dan_menit_ke_16_menjadi_no_show(): void
    {
        $booking = $this->booking(Booking::STATUS_APPROVED, '2026-11-11 10:00', '2026-11-11 12:00');
        $checkedIn = $this->booking(Booking::STATUS_CHECKED_IN, '2026-11-11 10:00', '2026-11-11 12:00', ['checked_in_at' => '2026-11-11 10:05']);

        $this->assertSame(0, $this->sweeper->sweep($this->at('10:15'))['no_show']);
        $this->assertSame(Booking::STATUS_APPROVED, $booking->fresh()->getStatus());

        $this->assertSame(1, $this->sweeper->sweep($this->at('10:16'))['no_show']);
        $this->assertSame(Booking::STATUS_NO_SHOW, $booking->fresh()->getStatus());
        $this->assertSame(Booking::STATUS_CHECKED_IN, $checkedIn->fresh()->getStatus());
    }

    public function test_auto_check_out_memakai_end_time_dan_ditandai_otomatis(): void
    {
        $ended = $this->booking(Booking::STATUS_CHECKED_IN, '2026-11-11 08:00', '2026-11-11 10:00', ['checked_in_at' => '2026-11-11 08:03']);
        $running = $this->booking(Booking::STATUS_CHECKED_IN, '2026-11-11 10:00', '2026-11-11 12:00', ['checked_in_at' => '2026-11-11 10:02']);

        $this->assertSame(0, $this->sweeper->sweep($this->at('10:00'))['completed']); // tepat di end_time belum lewat
        $result = $this->sweeper->sweep($this->at('11:30'));

        $this->assertSame(1, $result['completed']);
        $ended->refresh();
        $this->assertSame(Booking::STATUS_COMPLETED, $ended->getStatus());
        $this->assertSame('2026-11-11 10:00:00', $ended->checked_out_at->format('Y-m-d H:i:s')); // bukan 11:30
        $this->assertSame(Booking::CHECKOUT_AUTO, $ended->checkout_method);
        $this->assertTrue($ended->isAutoCheckedOut());
        $this->assertSame(Booking::STATUS_CHECKED_IN, $running->fresh()->getStatus());

        // Detail peminjaman menandai check-out otomatis.
        $this->travelTo($this->at('11:30'));
        $this->actingAs($this->owner)->get(route('bookings.show', $ended))
            ->assertSee('Check-out otomatis')
            ->assertSee('Check-out otomatis pada waktu selesai.');
    }

    public function test_check_out_lewat_scan_ditandai_scan(): void
    {
        $booking = $this->booking(Booking::STATUS_CHECKED_IN, '2026-11-11 08:00', '2026-11-11 10:00', ['checked_in_at' => '2026-11-11 08:03']);
        $booking->performCheckOut($this->at('09:30'));

        $this->assertSame(Booking::CHECKOUT_SCAN, $booking->fresh()->checkout_method);
        $this->assertFalse($booking->fresh()->isAutoCheckedOut());
    }

    public function test_pending_kedaluwarsa_ditolak_dengan_alasan_dan_tampil_seperti_penolakan_biasa(): void
    {
        $expired = $this->booking(Booking::STATUS_PENDING, '2026-11-11 08:00', '2026-11-11 10:00');
        $future = $this->booking(Booking::STATUS_PENDING, '2026-11-11 08:01', '2026-11-11 10:00');

        $this->assertSame(1, $this->sweeper->sweep($this->at('08:00'))['expired']);

        $expired->refresh();
        $this->assertSame(Booking::STATUS_REJECTED, $expired->getStatus());
        $this->assertSame('Tidak diproses sebelum waktu mulai', $expired->rejection_reason);
        $this->assertSame(BookingStatusSweeper::EXPIRED_REASON, $expired->rejection_reason);
        $this->assertSame(Booking::STATUS_PENDING, $future->fresh()->getStatus());

        $this->actingAs($this->owner)->get(route('bookings.show', $expired))
            ->assertSee('Ditolak')
            ->assertSee('Tidak diproses sebelum waktu mulai');
    }

    public function test_idempotent_dua_sweep_hasil_sama(): void
    {
        $this->booking(Booking::STATUS_APPROVED, '2026-11-11 06:00', '2026-11-11 07:00');
        $this->booking(Booking::STATUS_CHECKED_IN, '2026-11-11 05:00', '2026-11-11 06:00', ['checked_in_at' => '2026-11-11 05:01']);
        $this->booking(Booking::STATUS_PENDING, '2026-11-11 07:00', '2026-11-11 09:00');

        $first = $this->sweeper->sweep();
        $snapshot = Booking::orderBy('id')->get(['id', 'status', 'checked_out_at', 'checkout_method', 'rejection_reason'])->toArray();
        $second = $this->sweeper->sweep();

        $this->assertSame(['no_show' => 1, 'completed' => 1, 'expired' => 1], $first);
        $this->assertSame(['no_show' => 0, 'completed' => 0, 'expired' => 0], $second);
        $this->assertSame($snapshot, Booking::orderBy('id')->get(['id', 'status', 'checked_out_at', 'checkout_method', 'rejection_reason'])->toArray());
    }

    public function test_command_bookings_sweep_dan_jadwal_tiap_menit(): void
    {
        $booking = $this->booking(Booking::STATUS_APPROVED, '2026-11-11 06:00', '2026-11-11 07:00');

        $this->artisan('bookings:sweep')
            ->expectsOutput('Sweep status booking: 1 ghost (no_show), 0 check-out otomatis, 0 pengajuan kedaluwarsa.')
            ->assertSuccessful();
        $this->assertSame(Booking::STATUS_NO_SHOW, $booking->fresh()->getStatus());

        $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains($e->command ?? '', 'bookings:sweep'));
        $this->assertNotNull($event, 'bookings:sweep belum dijadwalkan');
        $this->assertSame('* * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_middleware_menyapu_saat_request_maksimal_sekali_per_menit(): void
    {
        $first = $this->booking(Booking::STATUS_APPROVED, '2026-11-11 07:00', '2026-11-11 07:30');
        $this->actingAs($this->owner)->get(route('bookings.mine'))->assertOk();
        $this->assertSame(Booking::STATUS_NO_SHOW, $first->fresh()->getStatus());

        // Booking lain menjadi ghost di menit yang sama: request berikutnya tidak menyapu lagi.
        $second = $this->booking(Booking::STATUS_APPROVED, '2026-11-11 07:40', '2026-11-11 08:30');
        $this->travelTo($this->at('08:00')->addSeconds(30));
        $this->get(route('dashboard'))->assertOk();
        $this->assertSame(Booking::STATUS_APPROVED, $second->fresh()->getStatus());

        // Lewat satu menit: disapu lagi.
        $this->travelTo($this->at('08:01')->addSeconds(5));
        $this->get(route('schedules.index'))->assertOk();
        $this->assertSame(Booking::STATUS_NO_SHOW, $second->fresh()->getStatus());
    }
}
