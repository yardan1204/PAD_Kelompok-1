<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Filter & pencarian Kelola Peminjaman (bookings.index) dan Peminjaman Saya (bookings.mine) — PR 3. */
class BookingListFilterTest extends TestCase
{
    use RefreshDatabase;

    private Room $lab;
    private Room $kelas;
    private User $andi;
    private User $budi;
    private User $pengelola;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $room = fn (string $code, string $name) => Room::create([
            'academic_unit_id' => $unit->id, 'code' => $code, 'type' => 'laboratory', 'name' => $name,
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->lab = $room('TULT-0805', 'Lab Komputer R1');
        $this->kelas = $room('KLS-201', 'Ruang Kelas 201');

        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Andi Pratama']);
        $this->budi = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Budi Santoso']);
        $this->pengelola = User::factory()->create(['role' => User::ROLE_LAB_HEAD]);

        foreach ([
            [$this->andi, $this->lab, '2026-11-12 08:00', Booking::STATUS_PENDING, 'Praktikum Basis Data'],
            [$this->andi, $this->kelas, '2026-11-20 10:00', Booking::STATUS_APPROVED, 'Rapat himpunan mahasiswa'],
            [$this->andi, $this->lab, '2026-10-05 13:00', Booking::STATUS_COMPLETED, 'Kerja kelompok'],
            [$this->budi, $this->lab, '2026-11-15 08:00', Booking::STATUS_REJECTED, 'Seminar kecerdasan buatan'],
            [$this->budi, $this->kelas, '2026-11-25 13:00', Booking::STATUS_PENDING, 'Rapat dosen wali'],
        ] as [$user, $room, $start, $status, $purpose]) {
            Booking::create([
                'room_id' => $room->id, 'user_id' => $user->id, 'requester_name' => $user->name,
                'purpose' => $purpose, 'participant_count' => 10, 'status' => $status,
                'start_time' => $start, 'end_time' => CarbonImmutable::parse($start)->addHours(2),
            ]);
        }
    }

    /** @return list<string> keperluan pada halaman hasil filter */
    private function purposes(string $route, array $query, ?User $as = null): array
    {
        return $this->actingAs($as ?? $this->pengelola)
            ->get(route($route, $query))
            ->assertOk()
            ->viewData('bookings')
            ->pluck('purpose')
            ->sort()
            ->values()
            ->all();
    }

    public function test_filter_tunggal_kata_kunci_status_ruang_dan_rentang_tanggal(): void
    {
        $this->assertCount(5, $this->purposes('bookings.index', []));

        // Kata kunci: keperluan, nama peminjam, kode ruang, nama ruang.
        $this->assertSame(['Rapat dosen wali', 'Rapat himpunan mahasiswa'], $this->purposes('bookings.index', ['q' => 'rapat']));
        $this->assertSame(['Rapat dosen wali', 'Seminar kecerdasan buatan'], $this->purposes('bookings.index', ['q' => 'Budi']));
        $this->assertSame(['Rapat dosen wali', 'Rapat himpunan mahasiswa'], $this->purposes('bookings.index', ['q' => 'KLS-201']));
        $this->assertSame(['Kerja kelompok', 'Praktikum Basis Data', 'Seminar kecerdasan buatan'], $this->purposes('bookings.index', ['q' => 'Lab Komputer']));

        $this->assertSame(['Praktikum Basis Data', 'Rapat dosen wali'], $this->purposes('bookings.index', ['status' => 'pending']));
        $this->assertSame(['Rapat dosen wali', 'Rapat himpunan mahasiswa'], $this->purposes('bookings.index', ['room_id' => $this->kelas->id]));
        $this->assertSame(['Praktikum Basis Data', 'Seminar kecerdasan buatan'], $this->purposes('bookings.index', ['from' => '2026-11-12', 'to' => '2026-11-15']));
        $this->assertSame(['Kerja kelompok'], $this->purposes('bookings.index', ['to' => '2026-10-31']));
    }

    public function test_kombinasi_filter(): void
    {
        $this->assertSame(['Rapat dosen wali'], $this->purposes('bookings.index', [
            'q' => 'rapat', 'status' => 'pending', 'room_id' => $this->kelas->id, 'from' => '2026-11-01', 'to' => '2026-11-30',
        ]));
        $this->assertSame([], $this->purposes('bookings.index', ['q' => 'rapat', 'status' => 'rejected']));
        // Rentang terbalik ditukar.
        $this->assertSame(['Praktikum Basis Data', 'Seminar kecerdasan buatan'], $this->purposes('bookings.index', ['from' => '2026-11-15', 'to' => '2026-11-12']));
    }

    public function test_filter_tidak_valid_diabaikan_tanpa_error(): void
    {
        $this->assertCount(5, $this->purposes('bookings.index', [
            'status' => 'bukan-status', 'room_id' => 'abc', 'from' => '31-12-2026', 'to' => 'besok', 'q' => ['x'],
        ]));
    }

    public function test_jumlah_hasil_reset_filter_dan_empty_state_khusus(): void
    {
        $this->actingAs($this->pengelola)
            ->get(route('bookings.index', ['status' => 'pending']))
            ->assertSee('2 pengajuan ditemukan')
            ->assertSee('Reset filter');

        $this->get(route('bookings.index', ['q' => 'tidak-ada-yang-cocok']))
            ->assertSee('0 pengajuan ditemukan')
            ->assertSee('Tidak ada peminjaman yang cocok')
            ->assertSee('href="' . route('bookings.index') . '"', false)
            ->assertDontSee('Belum ada peminjaman');

        $this->get(route('bookings.index'))->assertDontSee('Reset filter');
    }

    public function test_paginasi_mempertahankan_query_string(): void
    {
        foreach (range(1, 12) as $i) {
            Booking::create([
                'room_id' => $this->lab->id, 'user_id' => $this->budi->id, 'requester_name' => $this->budi->name,
                'purpose' => "Asistensi {$i}", 'participant_count' => 5, 'status' => Booking::STATUS_PENDING,
                'start_time' => CarbonImmutable::parse('2026-12-01 08:00')->addDays($i),
                'end_time' => CarbonImmutable::parse('2026-12-01 10:00')->addDays($i),
            ]);
        }

        $response = $this->actingAs($this->pengelola)->get(route('bookings.index', ['q' => 'Asistensi', 'status' => 'pending']));

        $this->assertSame(12, $response->viewData('bookings')->total());
        $response->assertSee('q=Asistensi&amp;status=pending&amp;page=2', false);
    }

    public function test_mode_mine_hanya_menyaring_data_milik_sendiri(): void
    {
        $this->assertSame(
            ['Kerja kelompok', 'Praktikum Basis Data', 'Rapat himpunan mahasiswa'],
            $this->purposes('bookings.mine', [], $this->andi)
        );
        $this->assertSame(['Praktikum Basis Data'], $this->purposes('bookings.mine', ['status' => 'pending'], $this->andi));
        $this->assertSame(['Rapat himpunan mahasiswa'], $this->purposes('bookings.mine', ['q' => 'rapat'], $this->andi));
        // Kata kunci milik peminjam lain tidak menembus batas user_id.
        $this->assertSame([], $this->purposes('bookings.mine', ['q' => 'Budi'], $this->andi));
        $this->assertSame([], $this->purposes('bookings.mine', ['q' => 'Seminar'], $this->andi));

        // Peminjam yang membuka /bookings diarahkan ke Peminjaman Saya dengan filter yang sama.
        $this->actingAs($this->andi)
            ->get(route('bookings.index', ['status' => 'pending']))
            ->assertRedirect(route('bookings.mine', ['status' => 'pending']));
    }
}
