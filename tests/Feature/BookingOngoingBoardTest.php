<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R1: board "Sedang berlangsung" terpisah dari "Riwayat pengajuan" tanpa duplikasi, untuk tiap role. */
class BookingOngoingBoardTest extends TestCase
{
    use RefreshDatabase;

    private User $andi;
    private User $budi;
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        // Selasa 8 Des 2026 14.00 WIB
        $this->travelTo(CarbonImmutable::parse('2026-12-08 14:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'LAB-01', 'type' => 'laboratory', 'name' => 'Lab Satu',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Andi Pratama']);
        $this->budi = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Budi Santoso']);

        // [kunci, pemilik, status, mulai, selesai, check-in]
        foreach ([
            ['dipakai', $this->andi, Booking::STATUS_CHECKED_IN, '13:30', '15:48', '13:31'],
            ['siap', $this->budi, Booking::STATUS_APPROVED, '14:10', '16:00', null],       // jendela 13.55–14.25: terbuka
            ['nanti', $this->andi, Booking::STATUS_APPROVED, '16:00', '17:00', null],      // jendela belum terbuka
            ['lewat', $this->andi, Booking::STATUS_COMPLETED, '08:00', '10:00', '08:01'],
            ['pending', $this->budi, Booking::STATUS_PENDING, '18:00', '19:00', null],
        ] as [$key, $user, $status, $start, $end, $checkIn]) {
            $this->ids[$key] = Booking::create([
                'room_id' => $room->id, 'user_id' => $user->id, 'requester_name' => $user->name,
                'purpose' => 'Kegiatan ' . $key, 'participant_count' => 10, 'status' => $status,
                'start_time' => "2026-12-08 {$start}", 'end_time' => "2026-12-08 {$end}",
                'checked_in_at' => $checkIn ? "2026-12-08 {$checkIn}" : null,
                'checked_out_at' => $status === Booking::STATUS_COMPLETED ? '2026-12-08 10:00' : null,
                'qr_token' => $status === Booking::STATUS_PENDING ? null : str_repeat($key[0], 40),
            ])->id;
        }
    }

    private function lists(string $route, User $as): array
    {
        $response = $this->actingAs($as)->get(route($route))->assertOk();

        return [
            $response,
            $response->viewData('ongoing')->modelKeys(),
            $response->viewData('bookings')->getCollection()->modelKeys(),
        ];
    }

    public function test_peminjaman_saya_memisahkan_board_dan_riwayat_tanpa_duplikasi(): void
    {
        [$response, $board, $history] = $this->lists('bookings.mine', $this->andi);

        $this->assertSame([$this->ids['dipakai']], $board);
        $this->assertEqualsCanonicalizing([$this->ids['nanti'], $this->ids['lewat']], $history);
        $this->assertEmpty(array_intersect($board, $history));

        $response->assertSeeInOrder(['Sedang berlangsung', 'Lab Satu', 'Sedang dipakai', 'Berakhir pukul', '15.48',
            'Pindai QR untuk check-out', 'Riwayat pengajuan', '2 pengajuan'])
            ->assertSee(route('scan.index'), false)
            ->assertDontSee('Peminjam:');
    }

    public function test_board_peminjam_lain_hanya_berisi_miliknya(): void
    {
        [$response, $board, $history] = $this->lists('bookings.mine', $this->budi);

        $this->assertSame([$this->ids['siap']], $board);
        $this->assertSame([$this->ids['pending']], $history);
        $response->assertSee('Siap check-in')->assertSee('Pindai QR untuk check-in');
    }

    public function test_kelola_peminjaman_board_semua_ruang_dengan_nama_peminjam_untuk_tiap_role(): void
    {
        foreach ([User::ROLE_LAB_HEAD, User::ROLE_ADMIN, User::ROLE_LEADER] as $role) {
            $user = User::factory()->create(['role' => $role]);
            [$response, $board, $history] = $this->lists('bookings.index', $user);

            $this->assertSame([$this->ids['dipakai'], $this->ids['siap']], $board, $role);
            $this->assertEqualsCanonicalizing([$this->ids['nanti'], $this->ids['lewat'], $this->ids['pending']], $history, $role);
            $this->assertEmpty(array_intersect($board, $history), $role);
            $response->assertSee('Peminjam:')->assertSee('Andi Pratama')->assertSee('Budi Santoso')
                ->assertDontSee('Pindai QR untuk'); // bukan pemilik booking di board
        }
    }

    public function test_board_kosong_menampilkan_pesan(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09 23:00', 'Asia/Jakarta'));

        [$response, $board] = $this->lists('bookings.mine', $this->andi);

        $this->assertSame([], $board);
        $response->assertSee('Tidak ada peminjaman yang sedang berlangsung.');
    }

    public function test_board_satu_query_tanpa_n_plus_1(): void
    {
        $this->actingAs($this->andi)->get(route('bookings.mine')); // sweep pertama
        \DB::enableQueryLog();
        app(\App\Services\BookingService::class)->ongoingBookings()->each(fn ($b) => [$b->room->name, $b->user->name]);
        $this->assertCount(3, \DB::getQueryLog()); // booking + room + user
    }
}
