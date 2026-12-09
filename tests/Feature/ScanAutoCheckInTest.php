<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Scan QR: check-in & check-out otomatis (B2). */
class ScanAutoCheckInTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private User $owner;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $this->room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'TULT-0807', 'type' => 'laboratory', 'name' => 'R2',
            'building' => 'TULT', 'capacity' => 48, 'status' => 'available',
        ]);
        $this->owner = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $this->booking = Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->owner->id, 'requester_name' => $this->owner->name,
            'purpose' => 'Praktikum PAD', 'participant_count' => 20, 'status' => Booking::STATUS_APPROVED,
            'start_time' => '2026-11-11 10:00', 'end_time' => '2026-11-11 12:00', 'qr_token' => 'KODECADANGAN123',
        ]);
        $this->actingAs($this->owner);
    }

    private function at(string $time): void
    {
        $this->travelTo(CarbonImmutable::parse("2026-11-11 {$time}", 'Asia/Jakarta'));
    }

    private function scan(array $data = ['auto' => 1])
    {
        return $this->post(route('scan.confirm', $this->room), $data);
    }

    public function test_scan_memicu_check_in_lalu_scan_kedua_check_out(): void
    {
        $this->at('09:50');
        $this->scan()->assertRedirect(route('scan.room', $this->room))->assertSessionHas('scan_done.action', 'check_in');
        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->getStatus());
        $this->assertSame('2026-11-11 09:50:00', $this->booking->fresh()->checked_in_at->format('Y-m-d H:i:s'));

        // Halaman hasil menampilkan keberhasilan + tautan detail (bukan evaluasi ulang).
        $this->get(route('scan.room', $this->room))
            ->assertSee('Check-in berhasil')
            ->assertSee(route('bookings.show', $this->booking), false)
            ->assertDontSee('data-auto-confirm', false);

        $this->at('11:30');
        $this->scan()->assertSessionHas('scan_done.action', 'check_out');
        $booking = $this->booking->fresh();
        $this->assertSame(Booking::STATUS_COMPLETED, $booking->getStatus());
        $this->assertSame(Booking::CHECKOUT_SCAN, $booking->checkout_method);
        $this->assertSame('2026-11-11 11:30:00', $booking->checked_out_at->format('Y-m-d H:i:s'));
    }

    public function test_scan_ulang_kurang_dari_60_detik_tidak_langsung_check_out(): void
    {
        $this->at('10:00');
        $this->scan();
        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->getStatus());

        // QR terbaca lagi 30 detik kemudian: tetap checked_in, kembali ke evaluasi dengan tombol manual.
        $this->travelTo(CarbonImmutable::parse('2026-11-11 10:00:30', 'Asia/Jakarta'));
        $this->scan()->assertRedirect(route('scan.room', $this->room))->assertSessionMissing('scan_done');
        $this->assertSame(Booking::STATUS_CHECKED_IN, $this->booking->fresh()->getStatus());

        $this->get(route('scan.room', $this->room))
            ->assertSee('Anda baru saja check-in')
            ->assertSee('Check-out sekarang')
            ->assertDontSee('data-auto-confirm', false);

        // Tombol manual (tanpa auto) tetap bisa check-out.
        $this->scan([])->assertSessionHas('scan_done.action', 'check_out');
        $this->assertSame(Booking::STATUS_COMPLETED, $this->booking->fresh()->getStatus());
    }

    public function test_scan_otomatis_setelah_60_detik_check_out(): void
    {
        $this->at('10:00');
        $this->scan();
        $this->travelTo(CarbonImmutable::parse('2026-11-11 10:01:01', 'Asia/Jakarta'));
        $this->scan()->assertSessionHas('scan_done.action', 'check_out');
        $this->assertSame(Booking::STATUS_COMPLETED, $this->booking->fresh()->getStatus());
    }

    public function test_di_luar_jendela_check_in_ditolak_dengan_alasan(): void
    {
        $this->at('09:40'); // jendela dibuka 09.45
        $this->scan()->assertRedirect(route('scan.room', $this->room))->assertSessionHas('error');
        $this->assertSame(Booking::STATUS_APPROVED, $this->booking->fresh()->getStatus());
        $this->get(route('scan.room', $this->room))
            ->assertSee('Belum bisa check-in / check-out')
            ->assertSee('Belum waktunya check-in, mulai 09.45');

        $this->at('10:20'); // lewat toleransi -> disapu menjadi no_show
        $this->scan()->assertSessionHas('error');
        $this->get(route('scan.room', $this->room))->assertSee('Batas check-in pukul 10.15 WIB sudah lewat');
        $this->assertSame(Booking::STATUS_NO_SHOW, $this->booking->fresh()->getStatus());
    }

    public function test_get_tidak_mengubah_data_dan_halaman_mengirim_post_otomatis(): void
    {
        $this->at('09:55');

        foreach (range(1, 3) as $i) {
            $this->get(route('scan.room', $this->room))
                ->assertOk()
                ->assertSee('Memproses check-in…')
                ->assertSee('data-auto-confirm', false)
                ->assertSee('<input type="hidden" name="auto" value="1">', false)
                ->assertSee('<noscript>', false);
        }
        $this->assertSame(Booking::STATUS_APPROVED, $this->booking->fresh()->getStatus());
        $this->assertNull($this->booking->fresh()->checked_in_at);

        // Setelah galat POST, halaman tidak mengirim ulang otomatis (cegah loop).
        $this->withSession(['error' => 'Galat sebelumnya'])->get(route('scan.room', $this->room))
            ->assertDontSee('data-auto-confirm', false)
            ->assertSee('Konfirmasi Check-in');
    }

    public function test_kode_cadangan_manual_menuju_halaman_hasil_yang_sama(): void
    {
        $this->at('09:55');
        $this->post(route('scan.manual'), ['code' => 'KODECADANGAN123'])->assertRedirect(route('scan.room', $this->room));
        $this->get(route('scan.room', $this->room))->assertSee('data-auto-confirm', false);
        $this->scan()->assertSessionHas('scan_done.action', 'check_in');
    }
}
