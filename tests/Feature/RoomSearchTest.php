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

    public function test_kata_kunci_pendek_atau_kosong_memberi_semua_ruang_berhalaman_sesuai_filter_lain(): void
    {
        foreach (range(1, 23) as $i) {
            $this->room(sprintf('K-%02d', $i), sprintf('Kelas %02d', $i));
        }
        $this->room('FTE-1', 'Lab Elektro', ['academic_unit_id' => $this->fte->id, 'type' => 'laboratory']);

        foreach ([null, '', ' ', 'a', ' - '] as $q) {
            $json = $this->suggest($q);
            $this->assertSame('all', $json['mode'], var_export($q, true));
            $this->assertSame(24, $json['total']);
            $this->assertCount(20, $json['rooms']);
            $this->assertTrue($json['has_more']);
            $this->assertSame([], $json['facilities']);
        }

        $page2 = $this->actingAs($this->user)->getJson(route('rooms.suggest', ['page' => 2]))->assertOk()->json();
        $this->assertCount(4, $page2['rooms']);
        $this->assertFalse($page2['has_more']);
        $this->assertSame(2, $page2['page']);

        // Filter lain ikut membatasi daftar.
        $filtered = $this->actingAs($this->user)->getJson(route('rooms.suggest', ['unit' => $this->fte->id]))->json();
        $this->assertSame(['FTE-1'], collect($filtered['rooms'])->pluck('code')->all());
        $this->assertSame(1, $filtered['total']);
        $this->assertSame(['FTE-1'], collect($this->actingAs($this->user)->getJson(route('rooms.suggest', ['q' => 'el', 'type' => 'laboratory']))->json('rooms'))->pluck('code')->all());

        $this->actingAs($this->user)->getJson(route('rooms.suggest', ['q' => str_repeat('x', 101)]))->assertStatus(422);
        $this->actingAs($this->user)->getJson(route('rooms.suggest', ['unit' => 999]))->assertStatus(422);
    }

    public function test_pencocokan_toleran_dan_awalan_lebih_dulu(): void
    {
        $this->room('FTE-LAB-101', 'Lab Elektronika Dasar', ['type' => 'laboratory']);
        $this->room('FIF-LAB-102', 'Lab Jaringan Komputer', ['type' => 'laboratory']);
        $this->room('FTE-LAB-202', 'Lab Internet of Things', ['type' => 'laboratory']);
        $this->room('KLS-301', 'Ruang Kelas 3.01');
        $this->room('AUD-1', 'Auditorium Lab Bersama');

        $this->assertSame(['FTE-LAB-101'], $this->codes('lab101'));        // tanda hubung diabaikan
        $this->assertSame(['FTE-LAB-101'], $this->codes('LAB 101'));       // spasi & huruf besar
        $this->assertSame(['FTE-LAB-202'], $this->codes('iot'));           // singkatan huruf awal kata
        $this->assertSame(['KLS-301'], $this->codes('kelas 301'));         // titik & spasi diabaikan
        $this->assertSame(['FTE-LAB-101', 'FTE-LAB-202'], $this->codes('fte-lab'));

        // Awalan kode/nama di atas (nama "Lab ..."), lalu yang hanya mengandung kata kunci
        // (label jenis "Class Lab" / nama "Auditorium Lab Bersama"); tiap kelompok urut nama.
        $this->assertSame(
            ['FTE-LAB-101', 'FTE-LAB-202', 'FIF-LAB-102', 'AUD-1', 'KLS-301'],
            collect($this->suggest('lab')['rooms'])->pluck('code')->all()
        );

        // Kolom rooms.index memakai normalisasi yang sama.
        $this->actingAs($this->user)->get(route('rooms.index', ['q' => 'lab101']))
            ->assertSee('data-room-code="FTE-LAB-101"', false)
            ->assertDontSee('data-room-code="FIF-LAB-102"', false);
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
        // Batas 120 permintaan/menit dihitung bersama untuk rooms.suggest & rooms.facets.
        foreach (range(1, 60) as $i) {
            $this->getJson(route('rooms.suggest', ['q' => 'lab']))->assertOk();
            $this->getJson(route('rooms.facets'))->assertOk();
        }
        $this->getJson(route('rooms.suggest', ['q' => 'lab']))->assertStatus(429);
        $this->getJson(route('rooms.facets'))->assertStatus(429);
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

    public function test_urutan_selalu_nama_dan_parameter_sort_diabaikan_tetapi_filter_tetap_jalan(): void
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
        // Parameter sort lama diabaikan (tanpa galat validasi), urutan tetap nama A–Z.
        $this->assertSame(['A', 'B', 'C'], $order(['sort' => 'capacity']));
        $this->assertSame(['A', 'B', 'C'], $order(['sort' => 'popular']));
        $this->get(route('rooms.index', ['sort' => 'acak']))->assertOk()->assertSessionHasNoErrors();
        // Filter lewat query string tetap jalan (bersama sort yang diabaikan).
        $this->assertSame(['B', 'C'], $order(['min_capacity' => 30, 'sort' => 'capacity']));

        $this->get(route('rooms.index'))
            ->assertDontSee('id="rooms-sort"', false)
            ->assertDontSee('Urutkan')
            ->assertSee('Hasil diperbarui otomatis saat filter diubah.')
            ->assertSee('data-live-results="rooms-results"', false)
            ->assertSee('id="rooms-results" data-live-region', false)
            // Tombol "Cari" hanya untuk tanpa JavaScript.
            ->assertSee('<noscript><button type="submit" class="cs-btn cs-btn-primary">Cari</button></noscript>', false);
    }

    public function test_chip_filter_aktif_dapat_dihapus_satu_per_satu_dan_jumlah_per_fasilitas(): void
    {
        $room = $this->room('KLS-1', 'Kelas Proyektor');
        Facility::create(['room_id' => $room->id, 'name' => 'Proyektor', 'quantity' => 1, 'status' => 'available']);
        $this->actingAs($this->user);

        $response = $this->get(route('rooms.index', ['q' => 'kelas', 'type' => 'classroom']))->assertOk();

        $response->assertSee('Kata kunci: kelas')
            ->assertSee('Jenis: Class Lab')
            ->assertSee('Reset filter')
            // Hapus satu filter: filter lain tetap.
            ->assertSee('href="' . e(route('rooms.index', ['type' => 'classroom'])) . '"', false)
            ->assertSee('href="' . e(route('rooms.index', ['q' => 'kelas'])) . '"', false)
            ->assertSee('Proyektor (1)');

        $this->get(route('rooms.index'))->assertDontSee('Filter aktif')->assertDontSee('Reset filter');
    }
}
