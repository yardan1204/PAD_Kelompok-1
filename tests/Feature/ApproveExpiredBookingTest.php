<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Http\Middleware\SweepBookingStatuses;
use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bug 5: pengajuan pending yang waktu mulainya sudah lewat tidak dapat disetujui. */
class ApproveExpiredBookingTest extends TestCase
{
    use RefreshDatabase;

    private User $labHead;
    private Booking $expired;
    private Booking $upcoming;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'R1', 'type' => 'laboratory', 'name' => 'Ruang R1',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $borrower = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Andi']);
        $this->labHead = User::factory()->create(['role' => User::ROLE_LAB_HEAD]);

        $make = fn (string $start, string $purpose) => Booking::create([
            'room_id' => $room->id, 'user_id' => $borrower->id, 'requester_name' => 'Andi', 'purpose' => $purpose,
            'participant_count' => 5, 'status' => Booking::STATUS_PENDING,
            'start_time' => $start, 'end_time' => CarbonImmutable::parse($start)->addHours(2),
        ]);
        $this->expired = $make('2026-11-11 11:00', 'Pengajuan lewat waktu');
        $this->upcoming = $make('2026-11-12 09:00', 'Pengajuan mendatang');
    }

    public function test_service_menolak_approve_pengajuan_yang_sudah_lewat(): void
    {
        try {
            app(BookingService::class)->approve($this->expired, $this->labHead);
            $this->fail('Approve pengajuan lewat waktu seharusnya ditolak.');
        } catch (BookingException $e) {
            $this->assertSame('Waktu mulai peminjaman sudah lewat, pengajuan tidak dapat disetujui.', $e->getMessage());
        }

        $this->expired->refresh();
        $this->assertSame(Booking::STATUS_PENDING, $this->expired->getStatus());
        $this->assertNull($this->expired->qr_token);

        // Tepat pada waktu mulai juga sudah tidak bisa disetujui.
        $this->travelTo(CarbonImmutable::parse('2026-11-12 09:00', 'Asia/Jakarta'));
        $this->expectException(BookingException::class);
        app(BookingService::class)->approve($this->upcoming, $this->labHead);
    }

    public function test_route_approve_lewat_waktu_kembali_dengan_galat_dan_yang_mendatang_berhasil(): void
    {
        // Penjaga server diuji tanpa sweep otomatis (sweep sendiri sudah menolak pengajuan kedaluwarsa,
        // lihat BookingStatusSweeperTest): pengajuan bisa saja lewat waktu di antara dua sweep.
        $this->withoutMiddleware(SweepBookingStatuses::class);

        $this->actingAs($this->labHead)
            ->from(route('bookings.index'))
            ->post(route('bookings.approve', $this->expired))
            ->assertRedirect(route('bookings.index'))
            ->assertSessionHas('error', 'Waktu mulai peminjaman sudah lewat, pengajuan tidak dapat disetujui.');
        $this->assertSame(Booking::STATUS_PENDING, $this->expired->fresh()->getStatus());

        $this->post(route('bookings.approve', $this->upcoming))->assertSessionHas('success');
        $this->assertSame(Booking::STATUS_APPROVED, $this->upcoming->fresh()->getStatus());
        $this->assertNotNull($this->upcoming->fresh()->qr_token);
    }

    public function test_tombol_setujui_tidak_tampil_untuk_pengajuan_lewat_waktu(): void
    {
        $this->withoutMiddleware(SweepBookingStatuses::class); // pengajuan lewat waktu yang belum disapu
        $this->actingAs($this->labHead);

        foreach ([route('bookings.index'), route('bookings.show', $this->expired)] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            $this->assertStringNotContainsString('action="' . route('bookings.approve', $this->expired) . '"', $html, $url);
            $this->assertStringContainsString('Waktu pengajuan sudah lewat', $html, $url);
            // Tolak & Hapus tetap tersedia.
            $this->assertStringContainsString('data-dialog-open="reject-' . $this->expired->id . '"', $html, $url);
            $this->assertStringContainsString('action="' . route('bookings.reject', $this->expired) . '"', $html, $url);
            $this->assertStringContainsString('action="' . route('bookings.destroy', $this->expired) . '"', $html, $url);
        }

        // Pengajuan yang belum dimulai tetap bisa disetujui.
        $this->get(route('bookings.show', $this->upcoming))
            ->assertSee('action="' . route('bookings.approve', $this->upcoming) . '"', false)
            ->assertDontSee('Waktu pengajuan sudah lewat');
    }
}
