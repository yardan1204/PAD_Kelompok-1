<?php

namespace Tests\Feature;

use App\Http\Middleware\SweepBookingStatuses;
use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\BookingStatusSweeper;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * R3: scan QR wajib konfirmasi tombol. GET (pemindai / kamera bawaan / kode cadangan) hanya menampilkan konfirmasi;
 * POST dengan token sekali pakai (±2 menit) yang mencatat check-in/check-out.
 */
class ScanConfirmationTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private User $andi;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(SweepBookingStatuses::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-09 13:55', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $this->room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'LAB-Q', 'type' => 'laboratory', 'name' => 'Lab QR',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $this->booking = Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->andi->id, 'requester_name' => $this->andi->name,
            'purpose' => 'Praktikum Jaringan', 'participant_count' => 20, 'status' => Booking::STATUS_APPROVED,
            'qr_token' => 'KODECADANGANQR', 'start_time' => '2026-12-09 14:00', 'end_time' => '2026-12-09 16:00',
        ]);
    }

    private function confirmPage()
    {
        return $this->actingAs($this->andi)->get(route('scan.room', $this->room))->assertOk();
    }

    private function confirm(?string $token)
    {
        return $this->actingAs($this->andi)->post(route('scan.confirm', $this->room), ['confirm_token' => $token]);
    }

    public function test_get_hanya_menampilkan_konfirmasi_tanpa_mengubah_data(): void
    {
        $page = $this->confirmPage()
            ->assertSee('Konfirmasi check-in')
            ->assertSee('LAB-Q — Lab QR')
            ->assertSee('Praktikum Jaringan')
            ->assertSee('Rab, 9 Des 2026 · 14.00–16.00 WIB')
            ->assertSee('Check-in sekarang')
            ->assertSee('Ya, check-in sekarang')
            ->assertSee('Batal')
            ->assertSee('name="confirm_token"', false)
            ->assertDontSee('data-auto-confirm', false);

        $this->assertSame(40, strlen($page->viewData('confirmToken')));
        // Dibuka berkali-kali (scan tidak sengaja): tetap tidak ada yang dicatat.
        $this->confirmPage();
        $this->assertSame(Booking::STATUS_APPROVED, $this->booking->fresh()->status);
        $this->assertNull($this->booking->fresh()->checked_in_at);

        // Kode cadangan juga hanya membuka halaman konfirmasi.
        $this->actingAs($this->andi)->post(route('scan.manual'), ['code' => 'KODECADANGANQR'])
            ->assertRedirect(route('scan.room', $this->room));
        $this->assertSame(Booking::STATUS_APPROVED, $this->booking->fresh()->status);
    }

    public function test_konfirmasi_dengan_token_valid_check_in_lalu_check_out(): void
    {
        $token = $this->confirmPage()->viewData('confirmToken');
        $this->confirm($token)
            ->assertRedirect(route('scan.room', $this->room))
            ->assertSessionHas('scan_done', fn ($done) => $done['action'] === 'check_in' && $done['booking_id'] === $this->booking->id);

        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->status);
        $this->assertSame('2026-12-09 13:55', $this->booking->fresh()->checked_in_at->format('Y-m-d H:i'));
        $this->get(route('scan.room', $this->room))->assertSee('Check-in berhasil')->assertSee('Lihat detail peminjaman');

        // Scan lagi 20 detik kemudian: konfirmasi check-out (tanpa penjaga 60 detik), belum dicatat sebelum tombol.
        $this->travel(20)->seconds();
        $token = $this->confirmPage()->assertSee('Ya, check-out sekarang')->viewData('confirmToken');
        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->status);

        $this->confirm($token)->assertSessionHas('scan_done', fn ($done) => $done['action'] === 'check_out');
        $booking = $this->booking->fresh();
        $this->assertSame(Booking::STATUS_COMPLETED, $booking->status);
        $this->assertSame(Booking::CHECKOUT_SCAN, $booking->checkout_method);
    }

    public function test_token_kedaluwarsa_ditolak(): void
    {
        $token = $this->confirmPage()->viewData('confirmToken');
        $this->travel(121)->seconds();

        $this->confirm($token)
            ->assertRedirect(route('scan.room', $this->room))
            ->assertSessionHas('error', 'Konfirmasi sudah kedaluwarsa atau sudah dipakai. Pindai ulang QR ruangan untuk melanjutkan.');
        $this->assertSame(Booking::STATUS_APPROVED, $this->booking->fresh()->status);
    }

    public function test_token_dipakai_ulang_ditolak(): void
    {
        $token = $this->confirmPage()->viewData('confirmToken');
        $this->confirm($token)->assertSessionHas('scan_done');
        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->status);

        // Kirim ulang token yang sama (mis. tombol Back lalu kirim lagi): tidak check-out.
        $this->confirm($token)->assertSessionHas('error', 'Konfirmasi sudah kedaluwarsa atau sudah dipakai. Pindai ulang QR ruangan untuk melanjutkan.');
        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->status);
    }

    public function test_status_booking_berubah_setelah_halaman_konfirmasi_ditolak(): void
    {
        // Halaman konfirmasi dibuka 14.14.30 (jendela check-in masih terbuka).
        $this->travelTo(CarbonImmutable::parse('2026-12-09 14:14:30', 'Asia/Jakarta'));
        $token = $this->confirmPage()->viewData('confirmToken');

        // Sebelum tombol ditekan (token masih berlaku), booking ditandai tidak hadir oleh sweeper (batas 14.15 lewat).
        $this->travelTo(CarbonImmutable::parse('2026-12-09 14:15:30', 'Asia/Jakarta'));
        app(BookingStatusSweeper::class)->sweep();
        $this->assertSame(Booking::STATUS_NO_SHOW, $this->booking->fresh()->status);

        $this->confirm($token)->assertSessionHas('error', fn ($message) => str_contains($message, 'Status peminjaman sudah berubah menjadi "Tidak hadir"'));
        $this->assertSame(Booking::STATUS_NO_SHOW, $this->booking->fresh()->status);
    }

    public function test_dua_halaman_konfirmasi_hanya_satu_yang_dicatat(): void
    {
        $first = $this->confirmPage()->viewData('confirmToken');
        $second = $this->confirmPage()->viewData('confirmToken');

        $this->confirm($first)->assertSessionHas('scan_done');
        $this->confirm($second)->assertSessionHas('error', fn ($message) => str_contains($message, 'sudah berubah menjadi "Check-in"'));
        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->status);
    }

    public function test_token_tidak_bisa_dipakai_user_lain_atau_tanpa_token(): void
    {
        $token = $this->confirmPage()->viewData('confirmToken');
        $other = User::factory()->create(['role' => User::ROLE_BORROWER]);

        $this->actingAs($other)->post(route('scan.confirm', $this->room), ['confirm_token' => $token])
            ->assertSessionHas('error');
        $this->actingAs($this->andi)->from(route('scan.room', $this->room))
            ->post(route('scan.confirm', $this->room), [])
            ->assertSessionHasErrors('confirm_token');

        $this->assertSame(Booking::STATUS_APPROVED, $this->booking->fresh()->status);
    }

    public function test_check_out_otomatis_dan_ghost_booking_tetap_oleh_sweeper(): void
    {
        $this->confirm($this->confirmPage()->viewData('confirmToken'));
        $this->travelTo(CarbonImmutable::parse('2026-12-09 16:05', 'Asia/Jakarta'));

        $this->assertSame(['no_show' => 0, 'completed' => 1, 'expired' => 0], app(BookingStatusSweeper::class)->sweep());
        $this->assertSame(Booking::CHECKOUT_AUTO, $this->booking->fresh()->checkout_method);
    }
}
