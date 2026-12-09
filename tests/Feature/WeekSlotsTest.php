<?php

namespace Tests\Feature;

use App\Http\Middleware\SweepBookingStatuses;
use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Services\CalendarService;
use App\Strategies\UtilizationCalculatorContext;
use App\Support\Utilization\UtilizationPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** R4: grid jam per 30 menit (CalendarService::weekSlots) dan tampilannya di Jadwal Ruangan. */
class WeekSlotsTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private User $andi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(SweepBookingStatuses::class);
        // Rabu 9 Des 2026 12.10 WIB; minggu: Senin 7 – Minggu 13 Des.
        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:10', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $this->room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'LAB-G', 'type' => 'laboratory', 'name' => 'Lab Grid',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Andi Rahasia']);

        // Jadwal tidak pas kelipatan 30 menit: 07.15–08.40 -> slot 07.00, 07.30, 08.00, 08.30.
        Schedule::create(['room_id' => $this->room->id, 'title' => 'PR ALPRO', 'start_time' => '2026-12-07 07:15', 'end_time' => '2026-12-07 08:40']);
        Schedule::create(['room_id' => $this->room->id, 'title' => 'Dibatalkan', 'status' => 'cancelled', 'start_time' => '2026-12-07 10:00', 'end_time' => '2026-12-07 11:00']);
        // Dua booking berurutan (digabung per booking) + pending + rejected (tidak tampil).
        $this->booking('Simul ERP', Booking::STATUS_APPROVED, '2026-12-10 18:00', '2026-12-10 20:00');
        $this->booking('Lanjutan ERP', Booking::STATUS_APPROVED, '2026-12-10 20:00', '2026-12-10 21:00');
        $this->booking('Rahasia himpunan', Booking::STATUS_PENDING, '2026-12-11 09:00', '2026-12-11 10:00');
        $this->booking('Ditolak', Booking::STATUS_REJECTED, '2026-12-11 13:00', '2026-12-11 14:00');
        $this->booking('Sudah selesai', Booking::STATUS_COMPLETED, '2026-12-09 08:00', '2026-12-09 09:00');
    }

    private function booking(string $purpose, string $status, string $start, string $end): Booking
    {
        return Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->andi->id, 'requester_name' => $this->andi->name,
            'purpose' => $purpose, 'participant_count' => 10, 'status' => $status, 'start_time' => $start, 'end_time' => $end,
        ]);
    }

    /** Sel pertama (bukan tertutup) pada tanggal & jam. */
    private function cell(array $week, string $date, string $time): array
    {
        return collect($week['grid'][$date])->firstWhere('time', $time);
    }

    public function test_isi_grid_tersedia_jadwal_booking_diajukan_lewat_dan_libur(): void
    {
        $week = app(CalendarService::class)->weekSlots($this->room, CarbonImmutable::parse('2026-12-10'));

        $this->assertSame('2026-12-07', $week['start']->toDateString());
        $this->assertSame('2026-12-10', $week['selected']->toDateString());
        $this->assertSame(50, $week['week_number']);
        $this->assertSame('06:00', $week['times'][0]);
        $this->assertSame('20:30', end($week['times']));
        $this->assertCount(7, $week['days']);
        $this->assertTrue($week['days'][3]['selected']);

        // Jadwal 07.15–08.40 menandai empat slot dan digabung (rowspan 4).
        $schedule = $this->cell($week, '2026-12-07', '07:00');
        $this->assertSame([CalendarService::SLOT_SCHEDULE, 'PR ALPRO', 4], [$schedule['state'], $schedule['title'], $schedule['rowspan']]);
        $this->assertSame(0, $this->cell($week, '2026-12-07', '08:30')['rowspan']);
        $this->assertSame(CalendarService::SLOT_AVAILABLE, $this->cell($week, '2026-12-07', '09:00')['state']);
        $this->assertSame(CalendarService::SLOT_AVAILABLE, $this->cell($week, '2026-12-07', '10:00')['state']); // jadwal batal

        // Booking berurutan: dua blok terpisah (bukan satu), masing-masing digabung.
        $simul = $this->cell($week, '2026-12-10', '18:00');
        $this->assertSame([CalendarService::SLOT_BOOKING, 'Simul ERP', 4, false], [$simul['state'], $simul['title'], $simul['rowspan'], $simul['past']]);
        $this->assertSame(['Lanjutan ERP', 2], [$this->cell($week, '2026-12-10', '20:00')['title'], $this->cell($week, '2026-12-10', '20:00')['rowspan']]);

        // Pending: "Diajukan" tanpa keperluan; rejected tidak tampil.
        $pending = $this->cell($week, '2026-12-11', '09:00');
        $this->assertSame(CalendarService::SLOT_PENDING, $pending['state']);
        $this->assertNull($pending['title']);
        $this->assertSame(CalendarService::SLOT_AVAILABLE, $this->cell($week, '2026-12-11', '13:00')['state']);

        // Sudah lewat: slot yang selesai sebelum 12.10 hari ini; slot 12.00–12.30 masih berjalan (belum lewat).
        $this->assertTrue($this->cell($week, '2026-12-09', '11:30')['past']);
        $this->assertFalse($this->cell($week, '2026-12-09', '12:00')['past']);
        $done = $this->cell($week, '2026-12-09', '08:00');
        $this->assertSame([CalendarService::SLOT_BOOKING, true], [$done['state'], $done['past']]);

        // Minggu libur: satu sel gabungan sepanjang hari.
        $sunday = $week['grid']['2026-12-13'];
        $this->assertSame(CalendarService::SLOT_CLOSED, $sunday[0]['state']);
        $this->assertSame(30, $sunday[0]['rowspan']);
        $this->assertTrue($week['days'][6]['closed']);
        $this->assertFalse($week['days'][5]['closed']); // Sabtu buka
    }

    public function test_okupansi_sama_dengan_utilisasi_terjadwal_strategy(): void
    {
        $week = app(CalendarService::class)->weekSlots($this->room, CarbonImmutable::parse('2026-12-10'));
        $expected = app(UtilizationCalculatorContext::class)->calculate(
            $this->room,
            new UtilizationPeriod(CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-13'))
        )->scheduledRate;

        $this->assertSame($expected, $week['occupancy']);
        // 1,4167 jam jadwal + 3 jam booking disetujui + 1 jam selesai = 5,4167 / 90 jam
        $this->assertSame(6.0, $week['occupancy']);
    }

    public function test_grid_satu_query_per_tabel(): void
    {
        DB::enableQueryLog();
        app(CalendarService::class)->daySlots($this->room, CarbonImmutable::parse('2026-12-10'));
        $this->assertCount(2, DB::getQueryLog()); // schedules + bookings
    }

    public function test_tampilan_grid_tabel_aksesibel_tautan_slot_dan_navigasi(): void
    {
        // Dilihat peminjam lain: pengajuan Andi hanya "Diajukan".
        $response = $this->actingAs(User::factory()->create(['role' => User::ROLE_BORROWER]))
            ->get(route('schedules.index', ['month' => '2026-12', 'room_id' => $this->room->id, 'date' => '2026-12-10']))
            ->assertOk();

        $create = fn (string $date, string $start) => e(route('bookings.create', ['room_id' => $this->room->id, 'date' => $date, 'start' => $start]));
        $grid = fn (string $date) => e(route('schedules.index', ['month' => substr($date, 0, 7), 'room_id' => $this->room->id, 'date' => $date])) . '#grid';

        $response->assertSee('Minggu ke-50 · Okupansi 6,0%')
            ->assertSee('<caption class="sr-only">', false)
            ->assertSee('<th scope="row" class="cs-week-grid-time">06.00</th>', false)
            ->assertSee('<th scope="row" class="cs-week-grid-time">20.30</th>', false)
            ->assertSee('rowspan="30"', false)
            ->assertSee('LIBUR')
            ->assertSee('data-selected="true" aria-current="date"', false)
            ->assertSee('Jadwal kuliah')
            ->assertSee('Peminjaman disetujui')
            ->assertDontSee('Rahasia himpunan')
            ->assertDontSee('Andi Rahasia')
            ->assertSee($create('2026-12-10', '06:00'), false)
            ->assertSee($create('2026-12-11', '09:00'), false) // diajukan: tetap bisa diajukan
            ->assertDontSee($create('2026-12-10', '18:00'), false)
            ->assertDontSee($create('2026-12-09', '11:30'), false) // lewat
            ->assertDontSee($create('2026-12-13', '08:00'), false) // libur
            ->assertSee($grid('2026-12-03'), false)  // minggu sebelumnya
            ->assertSee($grid('2026-12-17'), false)  // minggu berikutnya
            ->assertSee($grid('2026-12-09'), false)  // hari sebelumnya (ponsel)
            ->assertSee($grid('2026-12-11'), false); // hari berikutnya (ponsel)
    }

    public function test_grid_ruang_perawatan_tanpa_tautan_ajukan(): void
    {
        $this->room->update(['status' => 'maintenance']);

        $this->actingAs($this->andi)
            ->get(route('schedules.index', ['month' => '2026-12', 'room_id' => $this->room->id, 'date' => '2026-12-10']))
            ->assertOk()
            ->assertSee('id="grid"', false)
            ->assertDontSee('bookings/create?', false);
    }
}
