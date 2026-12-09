<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pencarian Jelajahi Ruangan (Tugas 1A): GET rooms.suggest, filter unit, urutan, chip & judul hasil. */
class RoomSearchTest extends TestCase
{
    use RefreshDatabase;

    private AcademicUnit $fri;
    private AcademicUnit $fte;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-11 10:00', 'Asia/Jakarta'));

        $this->fri = AcademicUnit::create(['code' => 'FRI', 'name' => 'Fakultas Rekayasa Industri']);
        $this->fte = AcademicUnit::create(['code' => 'FTE', 'name' => 'Fakultas Teknik Elektro']);
        $this->user = User::factory()->create(['role' => User::ROLE_BORROWER]);
    }

    private function room(string $code, string $name, array $attributes = []): Room
    {
        return Room::create($attributes + [
            'academic_unit_id' => $this->fri->id, 'code' => $code, 'name' => $name, 'type' => 'classroom',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
    }

    private function suggest(?string $q): array
    {
        return $this->actingAs($this->user)
            ->getJson(route('rooms.suggest', $q === null ? [] : ['q' => $q]))
            ->assertOk()
            ->json();
    }

    /** @return list<string> kode ruang di saran */
    private function codes(?string $q): array
    {
        return collect($this->suggest($q)['rooms'])->pluck('code')->sort()->values()->all();
    }

    public function test_saran_cocok_nama_kode_fasilitas_dan_unit(): void
    {
        $lab = $this->room('TULT-0805', 'Lab Komputer R1', ['type' => 'laboratory']);
        $this->room('KLS-201', 'Ruang Kelas 201');
        $elektro = $this->room('FTE-101', 'Lab Elektronika', ['academic_unit_id' => $this->fte->id, 'building' => 'Gedung FTE']);
        Facility::create(['room_id' => $elektro->id, 'name' => 'Osiloskop', 'quantity' => 8, 'status' => 'available']);
        Facility::create(['room_id' => $lab->id, 'name' => 'Proyektor', 'quantity' => 1, 'status' => 'available']);
        Facility::create(['room_id' => $elektro->id, 'name' => 'Proyektor', 'quantity' => 1, 'status' => 'available']);

        $this->assertSame(['TULT-0805'], $this->codes('komputer'));      // nama
        $this->assertSame(['KLS-201'], $this->codes('kls-2'));           // kode
        $this->assertSame(['FTE-101'], $this->codes('osilo'));           // fasilitas
        $this->assertSame(['FTE-101'], $this->codes('Teknik Elektro'));  // unit
        $this->assertSame(['TULT-0805'], $this->codes('Computer Lab'));  // label jenis

        $json = $this->suggest('proyek');
        $this->assertSame([['name' => 'Proyektor', 'rooms_count' => 2]], $json['facilities']);
        $this->assertSame(['FTE-101', 'TULT-0805'], collect($json['rooms'])->pluck('code')->sort()->values()->all());
        $this->assertSame(3, $json['total']); // 2 ruang + 1 fasilitas

        $room = collect($this->suggest('komputer')['rooms'])->first();
        $this->assertSame([
            'id' => $lab->id, 'code' => 'TULT-0805', 'name' => 'Lab Komputer R1', 'type_label' => 'Computer Lab',
            'capacity' => 40, 'unit' => 'Fakultas Rekayasa Industri', 'status' => 'available', 'status_label' => 'Tersedia',
            'url' => route('rooms.show', $lab),
        ], $room);
    }

    public function test_status_langsung_dari_room_status_service(): void
    {
        $this->room('R-MAINT', 'Ruang Perawatan', ['status' => 'maintenance']);
        $used = $this->room('R-USED', 'Ruang Dipakai');
        Booking::create([
            'room_id' => $used->id, 'user_id' => $this->user->id, 'purpose' => 'Kuliah', 'participant_count' => 5,
            'status' => Booking::STATUS_CHECKED_IN, 'start_time' => now()->subHour(), 'end_time' => now()->addHour(),
        ]);

        $statuses = collect($this->suggest('Ruang')['rooms'])->pluck('status', 'code')->sortKeys()->all();

        $this->assertSame(['R-MAINT' => 'maintenance', 'R-USED' => 'occupied'], $statuses);
    }

    public function test_maksimal_delapan_saran(): void
    {
        foreach (range(1, 12) as $i) {
            $room = $this->room("LAB-{$i}", "Lab Praktikum {$i}");
            Facility::create(['room_id' => $room->id, 'name' => "Lab kit {$i}", 'quantity' => 1, 'status' => 'available']);
        }

        $json = $this->suggest('lab');

        $this->assertSame(8, count($json['rooms']) + count($json['facilities']));
        $this->assertSame(8, $json['total']);
        $this->assertNotEmpty($json['rooms']);
    }

    public function test_kata_kunci_pendek_atau_kosong_tidak_memberi_saran(): void
    {
        $this->room('A1', 'Aula');

        foreach ([null, '', ' ', 'a', ' a '] as $q) {
            $json = $this->suggest($q);
            $this->assertSame([], $json['rooms'], var_export($q, true));
            $this->assertSame([], $json['facilities']);
            $this->assertSame(0, $json['total']);
        }

        $this->actingAs($this->user)->getJson(route('rooms.suggest', ['q' => str_repeat('x', 101)]))->assertStatus(422);
    }

    public function test_karakter_wildcard_dicari_apa_adanya(): void
    {
        $this->room('R_1', 'Ruang Garis Bawah');
        $this->room('R11', 'Ruang Sebelas');
        $this->room('P-100%', 'Ruang Persen');
        $this->room('P-1000', 'Ruang Seribu');

        $this->assertSame(['R_1'], $this->codes('R_1'));
        $this->assertSame(['P-100%'], $this->codes('0%'));
        $this->assertSame([], $this->codes('%%'));
        $this->assertSame([], $this->codes('__'));

        // Scope yang sama dipakai rooms.index.
        $this->actingAs($this->user)->get(route('rooms.index', ['q' => 'R_1']))
            ->assertSee('data-room-code="R_1"', false)
            ->assertDontSee('data-room-code="R11"', false);
    }

    public function test_tanpa_login_ditolak_dan_dibatasi_throttle(): void
    {
        $this->getJson(route('rooms.suggest', ['q' => 'lab']))->assertUnauthorized();
        $this->get(route('rooms.suggest', ['q' => 'lab']))->assertRedirect(route('login'));

        $this->actingAs($this->user);
        foreach (range(1, 60) as $i) {
            $this->getJson(route('rooms.suggest', ['q' => 'lab']))->assertOk();
        }
        $this->getJson(route('rooms.suggest', ['q' => 'lab']))->assertStatus(429);
    }

    public function test_filter_unit_badge_dan_kata_kunci_di_judul_hasil(): void
    {
        $this->room('FRI-1', 'Kelas FRI');
        $this->room('FTE-1', 'Kelas FTE', ['academic_unit_id' => $this->fte->id]);
        $this->actingAs($this->user);

        $response = $this->get(route('rooms.index', ['unit' => $this->fte->id]))->assertOk();
        $response->assertSee('data-room-code="FTE-1"', false)
            ->assertDontSee('data-room-code="FRI-1"', false)
            ->assertSee('<span class="cs-badge" data-status="completed">Fakultas Teknik Elektro</span>', false)
            ->assertSee('Unit: Fakultas Teknik Elektro');

        // Semua unit: badge disembunyikan, tidak ada lagi teks manual.
        $this->get(route('rooms.index'))
            ->assertDontSee('data-status="completed">Fakultas', false)
            ->assertDontSee('FRI · Telkom University');

        $this->get(route('rooms.index', ['q' => 'kelas']))->assertSee("2 ruangan ditemukan untuk &#039;kelas&#039;", false);
        $this->get(route('rooms.index', ['unit' => 999]))->assertSessionHasErrors('unit');
    }

    public function test_urutan_nama_kapasitas_dan_paling_sering_dipinjam(): void
    {
        $a = $this->room('A', 'Alpha', ['capacity' => 20]);
        $b = $this->room('B', 'Bravo', ['capacity' => 60]);
        $c = $this->room('C', 'Charlie', ['capacity' => 40]);
        foreach ([[$c, 3], [$a, 1]] as [$room, $count]) {
            foreach (range(1, $count) as $i) {
                Booking::create([
                    'room_id' => $room->id, 'user_id' => $this->user->id, 'purpose' => 'Uji', 'participant_count' => 5,
                    'status' => Booking::STATUS_COMPLETED, 'start_time' => now()->subDays($i), 'end_time' => now()->subDays($i)->addHour(),
                ]);
            }
        }
        $this->actingAs($this->user);
        $order = fn (array $query) => $this->get(route('rooms.index', $query))->viewData('rooms')->pluck('code')->all();

        $this->assertSame(['A', 'B', 'C'], $order([]));
        $this->assertSame(['B', 'C', 'A'], $order(['sort' => 'capacity']));
        $this->assertSame(['C', 'A', 'B'], $order(['sort' => 'popular']));
        $this->get(route('rooms.index', ['sort' => 'acak']))->assertSessionHasErrors('sort');
    }

    public function test_chip_filter_aktif_dapat_dihapus_satu_per_satu_dan_jumlah_per_fasilitas(): void
    {
        $room = $this->room('KLS-1', 'Kelas Proyektor');
        Facility::create(['room_id' => $room->id, 'name' => 'Proyektor', 'quantity' => 1, 'status' => 'available']);
        $this->actingAs($this->user);

        $response = $this->get(route('rooms.index', ['q' => 'kelas', 'type' => 'classroom', 'sort' => 'capacity']))->assertOk();

        $response->assertSee('Kata kunci: kelas')
            ->assertSee('Jenis: Class Lab')
            ->assertSee('Reset filter')
            // Hapus kata kunci: filter lain & urutan tetap.
            ->assertSee('href="' . e(route('rooms.index', ['type' => 'classroom', 'sort' => 'capacity'])) . '"', false)
            ->assertSee('href="' . e(route('rooms.index', ['q' => 'kelas', 'sort' => 'capacity'])) . '"', false)
            ->assertSee('Proyektor (1)');

        $this->get(route('rooms.index'))->assertDontSee('Filter aktif')->assertDontSee('Reset filter');
    }
}
