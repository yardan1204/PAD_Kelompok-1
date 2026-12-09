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

/**
 * Kalender bulanan Jadwal Ruangan per ruang: dropdown Bulan & Tahun, ruang wajib dipilih,
 * jumlah per status hanya untuk ruang itu, klik tanggal membuka grid jam (?date=YYYY-MM-DD#grid, lihat WeekSlotsTest).
 */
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
        $room = fn (string $code, string $status = 'available') => Room::create([
            'academic_unit_id' => $unit->id, 'code' => $code, 'type' => 'laboratory',
            'name' => "Ruang {$code}", 'building' => 'TULT', 'capacity' => 40, 'status' => $status,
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

    /** @return array<string, array> Y-m-d => sel */
    private function cells(array $calendar): array
    {
        return collect($calendar['weeks'])->flatten(1)->keyBy(fn ($cell) => $cell['date']->toDateString())->all();
    }

    public function test_tanpa_ruang_menampilkan_empty_state_tanpa_hitungan_dan_tanpa_query_agregat(): void
    {
        $this->booking($this->r1, '2026-11-12 08:00', Booking::STATUS_APPROVED);
        $this->actingAs($this->other);

        DB::enableQueryLog();
        $response = $this->get(route('schedules.index'))->assertOk();
        // Agregat kalender = COUNT per tanggal (GROUP BY DATE(start_time)); count(*) paginator tabel jadwal tidak dihitung.
        $aggregates = collect(DB::getQueryLog())->filter(fn ($q) => str_contains(strtolower($q['query']), 'group by date('));
        DB::disableQueryLog();

        $this->assertCount(0, $aggregates);
        $this->assertNull($response->viewData('calendar'));
        $this->assertNull($response->viewData('selectedRoom'));
        $response->assertSee('Pilih ruang untuk melihat jadwalnya.')
            ->assertSee('— Pilih ruang —')
            ->assertDontSee('Semua ruang')
            ->assertDontSee('disetujui ·')
            ->assertDontSee('Disetujui:')
            ->assertDontSee('Muat ulang')
            ->assertDontSee('Lompat ke tanggal')
            ->assertSee('Kalender diperbarui otomatis saat pilihan diubah.');

        // Tanpa ruang, service juga tidak menjalankan query.
        DB::flushQueryLog();
        DB::enableQueryLog();
        $grid = app(CalendarService::class)->month(CarbonImmutable::parse('2026-11-01'));
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(['approved' => 0, 'pending' => 0], $grid['totals']);
    }

    public function test_dropdown_bulan_tahun_dan_kombinasi_valid(): void
    {
        $this->schedule($this->r1, '2024-03-04 08:00'); // data paling awal -> tahun mulai 2024
        $this->actingAs($this->other);

        $response = $this->get(route('schedules.index', ['month' => '2026-12', 'room_id' => $this->r1->id]))->assertOk();
        $this->assertSame('2026-12-01', $response->viewData('month')->toDateString());
        $this->assertSame([2024, 2025, 2026, 2027], $response->viewData('years'));
        $this->assertSame('Januari', $response->viewData('monthNames')[1]);
        $response->assertSee('Desember 2026')
            ->assertSee('<option value="12" selected>Desember</option>', false)
            ->assertSee('<option value="2026" selected>2026</option>', false)
            ->assertSee('data-auto-submit', false)
            ->assertSee('<noscript><button type="submit" class="cs-btn cs-btn-primary">Tampilkan</button></noscript>', false);

        // Tanpa JS dropdown terkirim sebagai m & y.
        $byParts = $this->get(route('schedules.index', ['m' => 2, 'y' => 2025, 'room_id' => $this->r1->id]));
        $this->assertSame('2025-02-01', $byParts->viewData('month')->toDateString());

        // Bulan di luar rentang data tetap tampil dan tahunnya masuk pilihan.
        $this->assertContains(2030, $this->get(route('schedules.index', ['month' => '2030-05']))->viewData('years'));
    }

    public function test_bulan_tahun_dan_tanggal_tidak_valid_diabaikan(): void
    {
        $this->actingAs($this->other);

        foreach ([
            ['month' => 'abc'],
            ['month' => '2026-13'],
            ['month' => ['2026-12']],
            ['month' => '1850-01'],
            ['m' => 13, 'y' => 2026],
            ['m' => 5, 'y' => 'tahun'],
            ['m' => 5],
            ['room_id' => 'xyz'],
            ['room_id' => 999],
            ['date' => '2027-02-30'],
            ['date' => 'besok'],
        ] as $query) {
            $response = $this->get(route('schedules.index', $query))->assertOk();

            $this->assertSame('2026-11-01', $response->viewData('month')->toDateString(), json_encode($query));
            $this->assertNull($response->viewData('selectedRoom'), json_encode($query));
        }
    }

    public function test_hitungan_hanya_untuk_ruang_terpilih_dan_tanggal_di_luar_bulan(): void
    {
        $this->schedule($this->r1, '2026-11-09 08:00');
        $this->schedule($this->r1, '2026-11-09 13:00', 'cancelled');
        // Booking lampau yang terlaksana (approved lampau tanpa check-in akan disapu menjadi no_show).
        $this->booking($this->r1, '2026-11-09 15:00', Booking::STATUS_COMPLETED);
        $this->booking($this->r1, '2026-11-10 08:00', Booking::STATUS_COMPLETED);
        $this->booking($this->r1, '2026-11-10 10:00', Booking::STATUS_CHECKED_IN);
        $this->booking($this->r1, '2026-11-12 08:00', Booking::STATUS_PENDING);
        $this->booking($this->r1, '2026-11-12 13:00', Booking::STATUS_REJECTED);
        $this->booking($this->r1, '2026-11-12 15:00', Booking::STATUS_CANCELLED);
        $this->booking($this->r1, '2026-11-13 08:00', Booking::STATUS_NO_SHOW);
        $this->schedule($this->r1, '2026-10-30 08:00');                     // grid, di luar November
        $this->booking($this->r1, '2026-12-02 08:00', Booking::STATUS_PENDING); // grid, di luar November
        // Ruang lain tidak ikut dihitung.
        $this->schedule($this->r2, '2026-11-09 10:00');
        $this->booking($this->r2, '2026-11-12 10:00', Booking::STATUS_PENDING);

        $this->actingAs($this->other);
        $response = $this->get(route('schedules.index', ['month' => '2026-11', 'room_id' => $this->r1->id]))->assertOk();
        $calendar = $response->viewData('calendar');
        $cells = $this->cells($calendar);

        $this->assertSame(['approved' => 2, 'pending' => 0], $cells['2026-11-09']['counts']);
        $this->assertSame(['approved' => 2, 'pending' => 0], $cells['2026-11-10']['counts']);
        $this->assertSame(['approved' => 0, 'pending' => 1], $cells['2026-11-12']['counts']);
        $this->assertSame(['approved' => 0, 'pending' => 0], $cells['2026-11-13']['counts']);
        $this->assertFalse($cells['2026-10-30']['in_month']);
        $this->assertSame(['approved' => 1, 'pending' => 0], $cells['2026-10-30']['counts']);
        $this->assertFalse($cells['2026-12-02']['in_month']);
        $this->assertSame(['approved' => 0, 'pending' => 1], $cells['2026-12-02']['counts']);
        $this->assertSame(['approved' => 4, 'pending' => 1], $calendar['totals']);
        $this->assertTrue($cells['2026-11-11']['is_today']);

        $response->assertSee('di R1 — Ruang R1 · November 2026')
            ->assertSee('Disetujui: 2')
            ->assertSee('Menunggu: 1')
            ->assertSee('aria-current="date"', false)
            ->assertSee('href="' . e(route('schedules.index', ['month' => '2026-11', 'room_id' => $this->r1->id, 'date' => '2026-11-09'])) . '#grid"', false)
            // Sel di luar bulan membuka bulan itu dengan ruang yang sama.
            ->assertSee('href="' . e(route('schedules.index', ['month' => '2026-12', 'room_id' => $this->r1->id, 'date' => '2026-12-02'])) . '#grid"', false);

        $r2 = $this->cells($this->get(route('schedules.index', ['month' => '2026-11', 'room_id' => $this->r2->id]))->viewData('calendar'));
        $this->assertSame(['approved' => 1, 'pending' => 0], $r2['2026-11-09']['counts']);
        $this->assertSame(['approved' => 0, 'pending' => 1], $r2['2026-11-12']['counts']);
    }

    public function test_jumlah_dihitung_dengan_query_agregat_tanpa_n_plus_1(): void
    {
        foreach (range(1, 20) as $day) {
            $this->booking($this->r1, sprintf('2026-11-%02d 08:00', $day), Booking::STATUS_APPROVED);
            $this->schedule($this->r1, sprintf('2026-11-%02d 13:00', $day));
        }

        DB::enableQueryLog();
        $calendar = app(CalendarService::class)->month(CarbonImmutable::parse('2026-11-01'), $this->r1->id);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(3, $queries); // jadwal, booking disetujui, booking pending
        $this->assertSame(40, $calendar['totals']['approved']);
    }

    public function test_grid_tanggal_pending_tidak_bocor_dan_slot_ajukan_membawa_ruang(): void
    {
        $this->booking($this->r1, '2026-11-12 08:00', Booking::STATUS_PENDING, 'Rahasia acara himpunan');
        $this->booking($this->r1, '2026-11-12 13:00', Booking::STATUS_APPROVED, 'Kegiatan disetujui');

        $this->actingAs($this->other);
        $response = $this->get(route('schedules.index', ['room_id' => $this->r1->id, 'date' => '2026-11-12']))->assertOk();
        $create = fn (string $date, string $start) => e(route('bookings.create', ['room_id' => $this->r1->id, 'date' => $date, 'start' => $start]));

        $response->assertSee('id="grid"', false)
            ->assertSee('Kegiatan disetujui')
            ->assertSee('Diajukan')
            ->assertDontSee('Rahasia acara himpunan')
            ->assertDontSee('Pemilik Pending')
            ->assertSee($create('2026-11-12', '16:00'), false)
            ->assertSee($create('2026-11-12', '08:00'), false)   // pending: tetap bisa diajukan, dengan peringatan
            ->assertDontSee($create('2026-11-12', '13:00'), false) // sudah disetujui
            ->assertSee($create('2026-11-11', '12:00'), false)
            // Slot lampau tidak bisa diajukan.
            ->assertDontSee($create('2026-11-11', '11:30'), false)
            ->assertDontSee($create('2026-11-10', '16:00'), false);

        // Pimpinan tidak mengajukan peminjaman.
        $this->actingAs(User::factory()->create(['role' => User::ROLE_LEADER]))
            ->get(route('schedules.index', ['room_id' => $this->r1->id, 'date' => '2026-11-12']))
            ->assertSee('id="grid"', false)
            ->assertDontSee('bookings/create', false);
    }

    public function test_ruang_perawatan_tetap_tampil_dengan_tanda(): void
    {
        $maint = Room::create([
            'academic_unit_id' => $this->r1->academic_unit_id, 'code' => 'R9', 'type' => 'classroom',
            'name' => 'Ruang R9', 'building' => 'TULT', 'capacity' => 20, 'status' => 'maintenance',
        ]);

        $this->actingAs($this->other)->get(route('schedules.index'))
            ->assertSee('R9 — Ruang R9 · sedang perawatan')
            ->assertSee('data-source="select"', false)
            ->assertSee('data-select="calendar-room"', false);

        $this->get(route('schedules.index', ['room_id' => $maint->id]))->assertOk()
            ->assertSee('di R9 — Ruang R9');
    }
}
