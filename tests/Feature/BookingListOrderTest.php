<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Peminjaman Saya & Kelola Peminjaman: urut pengajuan terbaru, tanpa filter (Revisi A1). */
class BookingListOrderTest extends TestCase
{
    use RefreshDatabase;

    private User $andi;
    private User $pengelola;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'R1', 'type' => 'laboratory', 'name' => 'Ruang R1',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $budi = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $this->pengelola = User::factory()->create(['role' => User::ROLE_LAB_HEAD]);

        // [pemilik, diajukan, waktu mulai, keperluan] — waktu mulai sengaja tidak searah dengan waktu pengajuan.
        foreach ([
            [$this->andi, '2026-11-01 08:00', '2026-12-20 08:00', 'Diajukan pertama'],
            [$budi, '2026-11-05 08:00', '2026-11-15 08:00', 'Diajukan kedua'],
            [$this->andi, '2026-11-09 08:00', '2026-11-13 08:00', 'Diajukan ketiga'],
            [$this->andi, '2026-11-09 08:00', '2026-11-12 08:00', 'Diajukan keempat (seri)'],
        ] as [$user, $created, $start, $purpose]) {
            $booking = Booking::create([
                'room_id' => $room->id, 'user_id' => $user->id, 'requester_name' => $user->name, 'purpose' => $purpose,
                'participant_count' => 5, 'status' => Booking::STATUS_PENDING,
                'start_time' => $start, 'end_time' => CarbonImmutable::parse($start)->addHours(2),
            ]);
            $booking->forceFill(['created_at' => $created])->saveQuietly();
        }
    }

    private function purposes(string $route, User $as, array $query = []): array
    {
        return $this->actingAs($as)->get(route($route, $query))->assertOk()->viewData('bookings')->pluck('purpose')->all();
    }

    public function test_kelola_peminjaman_urut_pengajuan_terbaru_dengan_id_sebagai_pemecah_seri(): void
    {
        $this->assertSame(
            ['Diajukan keempat (seri)', 'Diajukan ketiga', 'Diajukan kedua', 'Diajukan pertama'],
            $this->purposes('bookings.index', $this->pengelola)
        );
    }

    public function test_peminjaman_saya_urut_terbaru_hanya_milik_sendiri(): void
    {
        $this->assertSame(
            ['Diajukan keempat (seri)', 'Diajukan ketiga', 'Diajukan pertama'],
            $this->purposes('bookings.mine', $this->andi)
        );
    }

    public function test_parameter_filter_lama_tidak_berpengaruh_dan_bar_filter_tidak_tampil(): void
    {
        $all = $this->purposes('bookings.index', $this->pengelola);

        $this->assertSame($all, $this->purposes('bookings.index', $this->pengelola, [
            'q' => 'kedua', 'status' => 'approved', 'room_id' => 999, 'from' => '2030-01-01', 'to' => '2030-12-31',
        ]));
        $this->assertCount(3, $this->purposes('bookings.mine', $this->andi, ['q' => 'tidak-ada', 'status' => 'rejected']));

        $this->actingAs($this->pengelola)->get(route('bookings.index'))
            ->assertSee('4 pengajuan')
            ->assertDontSee('aria-label="Filter peminjaman"', false)
            ->assertDontSee('name="status"', false)
            ->assertDontSee('Reset filter');
    }

    public function test_paginasi_sepuluh_per_halaman(): void
    {
        $room = Room::first();
        foreach (range(1, 9) as $i) {
            Booking::create([
                'room_id' => $room->id, 'user_id' => $this->andi->id, 'purpose' => "Tambahan {$i}", 'participant_count' => 5,
                'status' => Booking::STATUS_PENDING, 'start_time' => '2026-12-01 08:00', 'end_time' => '2026-12-01 10:00',
            ]);
        }

        $page = $this->actingAs($this->pengelola)->get(route('bookings.index'))->viewData('bookings');
        $this->assertSame(10, $page->perPage());
        $this->assertSame(13, $page->total());
        $this->assertCount(3, $this->get(route('bookings.index', ['page' => 2]))->viewData('bookings'));
    }
}
