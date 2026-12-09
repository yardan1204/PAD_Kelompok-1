<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Services\CalendarService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Kalender bulanan Jadwal Ruangan (PR 3): navigasi, query tidak valid, filter ruang, jumlah per status. */
class MonthlyCalendarTest extends TestCase
{
    use RefreshDatabase;

    private Room $r1;
    private Room $r2;
    private User $owner;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        // Rabu 11 Nov 2026 -> grid November: Senin 26 Okt s.d. Minggu 6 Des (6 minggu).
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $room = fn (string $code) => Room::create([
            'academic_unit_id' => $unit->id, 'code' => $code, 'type' => 'laboratory',
            'name' => "Ruang {$code}", 'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->r1 = $room('R1');
        $this->r2 = $room('R2');
        $this->owner = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Pemilik Pending']);
        $this->other = User::factory()->create(['role' => User::ROLE_BORROWER]);
    }

    private function schedule(Room $room, string $at, string $status = 'scheduled'): void
    {
        Schedule::create([
            'room_id' => $room->id, 'title' => "Kuliah {$at}", 'status' => $status,
            'start_time' => $at, 'end_time' => CarbonImmutable::parse($at)->addHours(2),
        ]);
    }

    private function booking(Room $room, string $at, string $status, string $purpose = 'Kegiatan'): Booking
    {
        return Booking::create([
            'room_id' => $room->id, 'user_id' => $this->owner->id, 'requester_name' => $this->owner->name,
            'purpose' => $purpose, 'participant_count' => 5, 'status' => $status,
            'start_time' => $at, 'end_time' => CarbonImmutable::parse($at)->addHours(2),
        ]);
    }

    /** @return array<string, array{date: mixed, in_month: bool, counts: array}> Y-m-d => sel */
    private function cells(array $month): array
    {
        return collect($month['weeks'])->flatten(1)->keyBy(fn ($cell) => $cell['date']->toDateString())->all();
    }

    public function test_bulan_berjalan_berupa_grid_minggu_penuh_dan_navigasi_bulan(): void
    {
        $this->actingAs($this->other);

        $response = $this->get(route('schedules.index'))->assertOk();
        $month = $response->viewData('month');

        $this->assertSame('2026-11-01', $month['month']->toDateString());
        $this->assertSame('2026-10-26', $month['start']->toDateString());
        $this->assertSame('2026-12-06', $month['end']->toDateString());
        $this->assertCount(6, $month['weeks']);
        foreach ($month['weeks'] as $week) {
            $this->assertCount(7, $week);
            $this->assertTrue($week[0]['date']->isMonday());
        }
        $response->assertSee('November 2026')
            ->assertSee('month=2026-10', false)
            ->assertSee('month=2026-12', false);

        $cells = $this->cells($month);
        $this->assertTrue($cells['2026-11-11']['is_today']);
        $this->assertTrue($cells['2026-11-10']['is_past']);
        $this->assertFalse($cells['2026-11-12']['is_past']);

        $december = $this->get(route('schedules.index', ['month' => '2026-12']))->assertOk();
        $this->assertSame('2026-12-01', $december->viewData('month')['month']->toDateString());
        $december->assertSee('Desember 2026')->assertSee('month=2027-01', false);

        // ?date menentukan bulan dan tanggal detail (minggu dari tanggal itu).
        $byDate = $this->get(route('schedules.index', ['date' => '2027-02-17']))->assertOk();
        $this->assertSame('2027-02-01', $byDate->viewData('month')['month']->toDateString());
        $this->assertSame('2027-02-15', $byDate->viewData('week')['start']->toDateString());
    }

    public function test_query_tidak_valid_kembali_ke_bulan_ini_tanpa_error(): void
    {
        $this->actingAs($this->other);

        foreach ([
            ['month' => 'abc'],
            ['month' => '2026-13'],
            ['date' => '2026-02-31'],
            ['date' => '11-12-2026'],
            ['room_id' => 'xyz'],
            ['room_id' => 999],
            ['month' => ['2026-12']],
            ['month' => '1850-01'],
        ] as $query) {
            $response = $this->get(route('schedules.index', $query))->assertOk();

            $this->assertSame('2026-11-01', $response->viewData('month')['month']->toDateString(), json_encode($query));
            $this->assertNull($response->viewData('roomId'));
        }
    }

    public function test_jumlah_per_status_dan_tanggal_di_luar_bulan(): void
    {
        $this->schedule($this->r1, '2026-11-09 08:00');
        $this->schedule($this->r2, '2026-11-09 10:00');
        $this->schedule($this->r1, '2026-11-09 13:00', 'cancelled');
        $this->booking($this->r1, '2026-11-09 15:00', Booking::STATUS_APPROVED);
        $this->booking($this->r1, '2026-11-10 08:00', Booking::STATUS_COMPLETED);
        $this->booking($this->r2, '2026-11-10 10:00', Booking::STATUS_CHECKED_IN);
        $this->booking($this->r1, '2026-11-12 08:00', Booking::STATUS_PENDING);
        $this->booking($this->r2, '2026-11-12 10:00', Booking::STATUS_PENDING);
        $this->booking($this->r1, '2026-11-12 13:00', Booking::STATUS_REJECTED);
        $this->booking($this->r1, '2026-11-12 15:00', Booking::STATUS_CANCELLED);
        $this->booking($this->r1, '2026-11-13 08:00', Booking::STATUS_NO_SHOW);
        // Di grid tetapi di luar bulan November.
        $this->schedule($this->r1, '2026-10-30 08:00');
        $this->booking($this->r1, '2026-12-02 08:00', Booking::STATUS_PENDING);
        // Di luar grid.
        $this->booking($this->r1, '2026-12-20 08:00', Booking::STATUS_APPROVED);

        $month = app(CalendarService::class)->month(CarbonImmutable::parse('2026-11-11'));
        $cells = $this->cells($month);

        $this->assertSame(['approved' => 3, 'pending' => 0], $cells['2026-11-09']['counts']);
        $this->assertSame(['approved' => 2, 'pending' => 0], $cells['2026-11-10']['counts']);
        $this->assertSame(['approved' => 0, 'pending' => 2], $cells['2026-11-12']['counts']);
        $this->assertSame(['approved' => 0, 'pending' => 0], $cells['2026-11-13']['counts']);

        $this->assertFalse($cells['2026-10-30']['in_month']);
        $this->assertSame(['approved' => 1, 'pending' => 0], $cells['2026-10-30']['counts']);
        $this->assertFalse($cells['2026-12-02']['in_month']);
        $this->assertSame(['approved' => 0, 'pending' => 1], $cells['2026-12-02']['counts']);

        // Total bulan hanya menghitung tanggal di dalam November.
        $this->assertSame(['approved' => 5, 'pending' => 2], $month['totals']);

        $this->actingAs($this->other)->get(route('schedules.index'))
            ->assertSee('5 disetujui')
            ->assertSee('2 menunggu')
            ->assertSee('Disetujui: 3')
            ->assertSee('Menunggu: 2');
    }

    public function test_jumlah_dihitung_dengan_query_agregat_tanpa_n_plus_1(): void
    {
        foreach (range(1, 20) as $day) {
            $this->booking($day % 2 ? $this->r1 : $this->r2, sprintf('2026-11-%02d 08:00', $day), Booking::STATUS_APPROVED);
            $this->schedule($this->r1, sprintf('2026-11-%02d 13:00', $day));
        }

        DB::enableQueryLog();
        $month = app(CalendarService::class)->month(CarbonImmutable::parse('2026-11-01'));
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(3, $queries); // jadwal, booking disetujui, booking pending
        $this->assertSame(40, $month['totals']['approved']);
    }

    public function test_filter_ruang_membatasi_jumlah_detail_dan_link_mempertahankan_ruang(): void
    {
        $this->schedule($this->r1, '2026-11-12 08:00');
        $this->booking($this->r2, '2026-11-12 10:00', Booking::STATUS_APPROVED, 'Kegiatan di R2');
        $this->booking($this->r2, '2026-11-12 13:00', Booking::STATUS_PENDING);

        $this->actingAs($this->other);
        $response = $this->get(route('schedules.index', ['room_id' => $this->r1->id, 'date' => '2026-11-12']))->assertOk();

        $this->assertSame($this->r1->id, $response->viewData('roomId'));
        $this->assertSame(['approved' => 1, 'pending' => 0], $this->cells($response->viewData('month'))['2026-11-12']['counts']);
        $this->assertSame(['Kuliah 2026-11-12 08:00'], collect($response->viewData('week')['days'])->flatMap(fn ($d) => $d['events'])->pluck('title')->all());

        $response->assertDontSee('Kegiatan di R2')
            ->assertSee('month=2026-10&amp;room_id=' . $this->r1->id, false)
            ->assertSee('month=2026-12&amp;room_id=' . $this->r1->id, false)
            ->assertSee('date=2026-11-20&amp;room_id=' . $this->r1->id, false);

        $all = $this->get(route('schedules.index', ['date' => '2026-11-12']));
        $this->assertSame(['approved' => 2, 'pending' => 1], $this->cells($all->viewData('month'))['2026-11-12']['counts']);
    }

    public function test_detail_pending_tidak_bocor_ke_peminjam_lain(): void
    {
        $this->booking($this->r1, '2026-11-12 08:00', Booking::STATUS_PENDING, 'Rahasia acara himpunan');
        $this->booking($this->r1, '2026-11-12 13:00', Booking::STATUS_APPROVED, 'Kegiatan disetujui');

        $this->actingAs($this->other)
            ->get(route('schedules.index', ['date' => '2026-11-12']))
            ->assertOk()
            ->assertSee('Menunggu: 1')
            ->assertSee('Kegiatan disetujui')
            ->assertDontSee('Rahasia acara himpunan')
            ->assertDontSee('Pemilik Pending');
    }

    public function test_tombol_ajukan_di_tanggal_ini_tidak_muncul_untuk_tanggal_lampau(): void
    {
        $this->actingAs($this->other);

        $this->get(route('schedules.index', ['date' => '2026-11-12', 'room_id' => $this->r2->id]))
            ->assertSee('Ajukan peminjaman di tanggal ini')
            ->assertSee(e(route('bookings.create', ['date' => '2026-11-12', 'room_id' => $this->r2->id])), false);

        $this->get(route('schedules.index', ['date' => '2026-11-11']))->assertSee('Ajukan peminjaman di tanggal ini');
        $this->get(route('schedules.index', ['date' => '2026-11-10']))->assertDontSee('Ajukan peminjaman di tanggal ini');

        // Pimpinan tidak mengajukan peminjaman.
        $this->actingAs(User::factory()->create(['role' => User::ROLE_LEADER]))
            ->get(route('schedules.index', ['date' => '2026-11-12']))
            ->assertDontSee('Ajukan peminjaman di tanggal ini');
    }
}
