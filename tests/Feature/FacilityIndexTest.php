<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Facility;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** B1: halaman global "Fasilitas" (facilities.index) dan menu sidebar yang aktif. */
class FacilityIndexTest extends TestCase
{
    use RefreshDatabase;

    private Room $lab;
    private Room $kelas;

    protected function setUp(): void
    {
        parent::setUp();
        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $make = fn (string $code, string $name) => Room::create([
            'academic_unit_id' => $unit->id, 'code' => $code, 'type' => 'laboratory', 'name' => $name,
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->lab = $make('LAB-A', 'Lab Alpha');
        $this->kelas = $make('KLS-B', 'Kelas Beta');

        foreach ([
            [$this->lab, 'Proyektor', 1, 'available'],
            [$this->lab, 'Komputer', 30, 'damaged'],
            [$this->kelas, 'Proyektor Epson', 1, 'maintenance'],
            [$this->kelas, 'AC', 2, 'available'],
        ] as [$room, $name, $qty, $status]) {
            Facility::create(['room_id' => $room->id, 'name' => $name, 'quantity' => $qty, 'status' => $status]);
        }
    }

    private function names(array $query = []): array
    {
        return $this->get(route('facilities.index', $query))->assertOk()->viewData('facilities')->pluck('name')->all();
    }

    public function test_admin_dan_kepala_lab_bisa_membuka_peminjam_dan_pimpinan_ditolak(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_LAB_HEAD] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('facilities.index'))
                ->assertOk()
                ->assertSee('Fasilitas.')
                ->assertSee('4 fasilitas')
                ->assertSee(route('rooms.facilities.index', $this->lab), false)
                ->assertSee(route('facilities.edit', Facility::where('name', 'AC')->first()), false)
                ->assertSee('data-confirm=', false)
                ->assertSee('Rusak')
                ->assertSee('Perawatan');
        }

        foreach ([User::ROLE_BORROWER, User::ROLE_LEADER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))->get(route('facilities.index'))->assertForbidden();
        }
    }

    public function test_filter_ruang_status_dan_cari_nama(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));

        $this->assertSame(['AC', 'Komputer', 'Proyektor', 'Proyektor Epson'], $this->names());
        $this->assertSame(['Komputer', 'Proyektor'], $this->names(['room_id' => $this->lab->id]));
        $this->assertSame(['Proyektor Epson'], $this->names(['status' => 'maintenance']));
        $this->assertSame(['Proyektor', 'Proyektor Epson'], $this->names(['q' => 'proyek']));
        $this->assertSame(['Proyektor'], $this->names(['q' => 'proyektor', 'room_id' => $this->lab->id]));
        // Nilai tidak valid diabaikan.
        $this->assertCount(4, $this->names(['room_id' => 999, 'status' => 'hilang']));

        $this->get(route('facilities.index', ['q' => 'tidak-ada']))
            ->assertSee('Tidak ada fasilitas yang cocok dengan filter.')
            ->assertSee('>Reset</a>', false);
    }

    public function test_paginasi_15_dengan_query_string_dan_tanpa_n_plus_1(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        foreach (range(1, 20) as $i) {
            Facility::create(['room_id' => $this->kelas->id, 'name' => "Kursi {$i}", 'quantity' => 1, 'status' => 'available']);
        }

        $page = $this->get(route('facilities.index', ['room_id' => $this->kelas->id]))->viewData('facilities');
        $this->assertSame(15, $page->perPage());
        $this->assertSame(22, $page->total());
        $this->assertStringContainsString('room_id=' . $this->kelas->id, $page->nextPageUrl());

        DB::enableQueryLog();
        $this->get(route('facilities.index'));
        $roomQueries = collect(DB::getQueryLog())->filter(fn ($q) => str_contains($q['query'], 'from "rooms"'))->count();
        $this->assertLessThanOrEqual(2, $roomQueries); // daftar ruang filter + eager load relasi
    }

    public function test_kosong_dan_tambah_fasilitas_mengarah_ke_halaman_ruang(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_LAB_HEAD]));

        $this->get(route('facilities.index', ['add_room' => $this->kelas->id]))
            ->assertRedirect(route('rooms.facilities.index', $this->kelas));

        Facility::query()->delete();
        $this->get(route('facilities.index'))->assertSee('Belum ada fasilitas.');
    }

    public function test_menu_sidebar_aktif_sesuai_halaman(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $active = fn (string $url) => collect(
            (new \DOMXPath(tap(new \DOMDocument(), fn ($d) => @$d->loadHTML($this->get($url)->getContent())))
            )->query('//nav//a[@aria-current="page"]|//aside//a[@aria-current="page"]')
        )->map(fn ($a) => trim($a->textContent))->unique()->values()->all();

        $this->assertSame(['Fasilitas'], $active(route('facilities.index')));
        $this->assertSame(['Fasilitas'], $active(route('rooms.facilities.index', $this->lab)));
        $this->assertSame(['Fasilitas'], $active(route('facilities.edit', Facility::first())));
        $this->assertSame(['Ruangan & Foto'], $active(route('rooms.manage')));

        $this->get(route('rooms.facilities.index', $this->lab))->assertSee(route('facilities.index') . '"', false)->assertSee('Semua fasilitas');
        $this->get(route('facilities.edit', Facility::first()))->assertSee('Semua fasilitas');
    }
}
