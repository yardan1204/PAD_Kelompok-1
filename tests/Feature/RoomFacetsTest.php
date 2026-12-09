<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Facility;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use App\Http\Middleware\SweepBookingStatuses;
use Tests\TestCase;

/** Filter faset Jelajahi Ruangan: GET rooms.facets & render awal rooms.index (Revisi 2b). */
class RoomFacetsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicUnit $fri;
    private AcademicUnit $fte;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fri = AcademicUnit::create(['code' => 'FRI', 'name' => 'Fakultas Rekayasa Industri']);
        $this->fte = AcademicUnit::create(['code' => 'FTE', 'name' => 'Fakultas Teknik Elektro']);
        $this->user = User::factory()->create(['role' => User::ROLE_BORROWER]);

        // kode => [unit, jenis, kapasitas, fasilitas]
        foreach ([
            'L1' => [$this->fri, 'laboratory', 40, ['PC Komputer', 'Proyektor']],
            'L2' => [$this->fri, 'laboratory', 30, ['PC Komputer']],
            'K1' => [$this->fri, 'classroom', 60, ['Proyektor']],
            'E1' => [$this->fte, 'laboratory', 24, ['Osiloskop']],
        ] as $code => [$unit, $type, $capacity, $facilities]) {
            $room = Room::create([
                'academic_unit_id' => $unit->id, 'code' => $code, 'name' => "Ruang {$code}", 'type' => $type,
                'building' => 'TULT', 'capacity' => $capacity, 'status' => 'available',
            ]);
            foreach ($facilities as $name) {
                Facility::create(['room_id' => $room->id, 'name' => $name, 'quantity' => 1, 'status' => 'available']);
            }
        }
    }

    private function facets(array $query = []): array
    {
        return $this->actingAs($this->user)->getJson(route('rooms.facets', $query))->assertOk()->json();
    }

    /** @return array<string|int, int> value => count */
    private function counts(array $facets, string $dimension): array
    {
        return collect($facets[$dimension])->pluck('count', 'value')->all();
    }

    public function test_tanpa_filter_menghitung_semua_ruang(): void
    {
        $f = $this->facets();

        $this->assertSame(4, $f['total']);
        $this->assertSame(['laboratory' => 3, 'classroom' => 1], $this->counts($f, 'types'));
        $this->assertSame([$this->fri->id => 3, $this->fte->id => 1], $this->counts($f, 'units'));
        $this->assertSame(['Osiloskop' => 1, 'PC Komputer' => 2, 'Proyektor' => 2], $this->counts($f, 'facilities'));
        $this->assertSame(['min' => 24, 'max' => 60], $f['capacity']);
        $this->assertSame(['value' => 'laboratory', 'label' => 'Computer Lab', 'count' => 3], $f['types'][0]);
    }

    public function test_jumlah_tiap_dimensi_mengecualikan_dimensinya_sendiri(): void
    {
        $f = $this->facets(['type' => 'laboratory']);

        // Jenis tidak dibatasi filter jenis (tetap bisa pindah ke Class Lab)...
        $this->assertSame(['laboratory' => 3, 'classroom' => 1], $this->counts($f, 'types'));
        // ...tetapi dimensi lain mengikuti filter jenis.
        $this->assertSame([$this->fri->id => 2, $this->fte->id => 1], $this->counts($f, 'units'));
        $this->assertSame(['Osiloskop' => 1, 'PC Komputer' => 2, 'Proyektor' => 1], $this->counts($f, 'facilities'));
        $this->assertSame(['min' => 24, 'max' => 40], $f['capacity']);
        $this->assertSame(3, $f['total']);

        $f = $this->facets(['facility' => 'Proyektor']);
        $this->assertSame(['Osiloskop' => 1, 'PC Komputer' => 2, 'Proyektor' => 2], $this->counts($f, 'facilities'));
        $this->assertSame(['laboratory' => 1, 'classroom' => 1], $this->counts($f, 'types'));
        $this->assertSame(2, $f['total']);
    }

    public function test_kombinasi_filter_dan_opsi_nol_di_bawah(): void
    {
        $f = $this->facets(['unit' => $this->fte->id, 'min_capacity' => 20, 'q' => 'ruang']);

        $this->assertSame(1, $f['total']);
        $this->assertSame(['laboratory' => 1, 'classroom' => 0], $this->counts($f, 'types'));
        // Opsi berjumlah 0 dipindah ke bawah.
        $this->assertSame(['Osiloskop', 'PC Komputer', 'Proyektor'], collect($f['facilities'])->pluck('value')->all());
        $this->assertSame([1, 0, 0], collect($f['facilities'])->pluck('count')->all());
        // Unit tidak dibatasi filter unit: keduanya > 0, tetap urut nama.
        $this->assertSame([$this->fri->id, $this->fte->id], collect($f['units'])->pluck('value')->all());
        $this->assertSame([3, 1], collect($f['units'])->pluck('count')->all());

        // Kapasitas mengabaikan filter Peserta itu sendiri.
        $this->assertSame(['min' => 24, 'max' => 24], $f['capacity']);

        $empty = $this->facets(['q' => 'tidak-ada']);
        $this->assertSame(0, $empty['total']);
        $this->assertSame(['min' => null, 'max' => null], $empty['capacity']);
    }

    public function test_query_agregat_per_dimensi_tanpa_n_plus_1(): void
    {
        foreach (range(1, 15) as $i) {
            Room::create([
                'academic_unit_id' => $this->fri->id, 'code' => "X{$i}", 'name' => "Ruang X{$i}", 'type' => 'classroom',
                'building' => 'TULT', 'capacity' => 30, 'status' => 'available',
            ]);
        }

        // Hanya query halaman yang dihitung (sweep status booking dijalankan maks. sekali per menit).
        $this->withoutMiddleware(SweepBookingStatuses::class);
        $this->actingAs($this->user);
        DB::enableQueryLog();
        $this->getJson(route('rooms.facets', ['type' => 'classroom']))->assertOk();
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn ($q) => ! str_contains($q, 'users') && ! str_contains($q, 'sessions'));
        DB::disableQueryLog();

        // jenis, unit, fasilitas, kapasitas, total + daftar unit & nama fasilitas = 7, tidak bergantung jumlah ruang.
        $this->assertCount(7, $queries);
    }

    public function test_nilai_tidak_valid_dan_tanpa_login_ditolak(): void
    {
        $this->actingAs($this->user);
        $this->getJson(route('rooms.facets', ['type' => 'auditorium']))->assertStatus(422)->assertJsonValidationErrors('type');
        $this->getJson(route('rooms.facets', ['unit' => 999]))->assertStatus(422)->assertJsonValidationErrors('unit');
        $this->getJson(route('rooms.facets', ['min_capacity' => 0]))->assertStatus(422);

        auth()->logout();
        $this->getJson(route('rooms.facets'))->assertUnauthorized();
    }

    public function test_render_server_tanpa_js_menampilkan_facets(): void
    {
        $html = $this->actingAs($this->user)
            ->get(route('rooms.index', ['type' => 'classroom']))
            ->assertOk()
            ->assertViewHas('facets')
            ->getContent();

        // Jenis tetap bisa dipindah; dimensi lain mengikuti filter jenis; opsi 0 nonaktif & di bawah.
        $this->assertMatchesRegularExpression('/<option value="laboratory"\s*>Computer Lab \(3\)</', $html);
        $this->assertMatchesRegularExpression('/<option value="classroom" selected\s*>Class Lab \(1\)</', $html);
        $this->assertMatchesRegularExpression('/value="Proyektor"[^>]*>Proyektor \(1\)</', $html);
        $this->assertMatchesRegularExpression('/value="Osiloskop"[^>]*disabled[^>]*>Osiloskop \(0\)</', $html);
        $this->assertLessThan(strpos($html, 'value="Osiloskop"'), strpos($html, 'value="Proyektor"'));
        $this->assertMatchesRegularExpression('/<option value="' . $this->fte->id . '"\s*disabled\s*>Fakultas Teknik Elektro \(0\)</', $html);
        $this->assertStringContainsString('max="60" placeholder="Maks. 60"', $html);
        $this->assertStringContainsString('data-live-results="rooms-results"', $html); // faset ikut diperbarui otomatis

        // Nilai terpilih yang menjadi 0 tetap tampil (tidak dihapus diam-diam) dan tidak dinonaktifkan.
        $html = $this->get(route('rooms.index', ['type' => 'classroom', 'facility' => 'Osiloskop']))->getContent();
        $this->assertMatchesRegularExpression('/value="Osiloskop"[^>]*selected\s*>Osiloskop \(0\)</', $html);
        $this->assertStringContainsString('0 ruangan ditemukan', $html);
    }
}
