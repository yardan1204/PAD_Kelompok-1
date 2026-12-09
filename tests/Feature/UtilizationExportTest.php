<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Strategies\UtilizationCalculatorContext;
use App\Support\Utilization\UtilizationPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** Ekspor Laporan Utilisasi ke XLSX (B1). */
class UtilizationExportTest extends TestCase
{
    use RefreshDatabase;

    private const QUERY = ['start' => '2026-11-02', 'end' => '2026-11-15'];

    private Room $lab;
    private Room $kelas;
    private User $labHead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-20 12:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'Fakultas Rekayasa Industri']);
        $this->lab = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'TULT-0805', 'type' => 'laboratory', 'name' => 'R1',
            'building' => 'TULT', 'floor' => '8', 'capacity' => 48, 'status' => 'available',
        ]);
        $this->kelas = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'KLS/201:A', 'type' => 'classroom', 'name' => 'Kelas 201',
            'building' => 'Gedung FRI', 'capacity' => 60, 'status' => 'maintenance',
        ]);
        Facility::create(['room_id' => $this->lab->id, 'name' => 'PC Komputer', 'quantity' => 48, 'status' => 'available']);

        $this->labHead = User::factory()->create(['role' => User::ROLE_LAB_HEAD, 'name' => 'Kepala Lab']);
        $borrower = User::factory()->create(['role' => User::ROLE_BORROWER, 'name' => 'Andi']);

        // Minggu 1 (2–8 Nov): jadwal + 2 booking terlaksana + 1 ghost; minggu 2: 1 booking terlaksana.
        Schedule::create(['room_id' => $this->lab->id, 'title' => 'Praktikum Basis Data', 'status' => 'scheduled',
            'start_time' => '2026-11-03 08:00', 'end_time' => '2026-11-03 10:00']);
        foreach ([
            ['2026-11-04 08:00', '2026-11-04 12:00', Booking::STATUS_COMPLETED, '2026-11-04 08:05', '2026-11-04 11:50', 'scan'],
            ['2026-11-05 13:00', '2026-11-05 15:00', Booking::STATUS_COMPLETED, '2026-11-05 13:00', '2026-11-05 15:00', 'auto'],
            ['2026-11-06 08:00', '2026-11-06 10:00', Booking::STATUS_APPROVED, null, null, null], // disapu jadi no_show
            ['2026-11-10 09:00', '2026-11-10 11:00', Booking::STATUS_COMPLETED, '2026-11-10 09:10', '2026-11-10 11:00', 'scan'],
        ] as [$start, $end, $status, $in, $out, $method]) {
            Booking::create([
                'room_id' => $this->lab->id, 'user_id' => $borrower->id, 'requester_name' => 'Andi', 'purpose' => 'Kegiatan ' . $start,
                'participant_count' => 20, 'status' => $status, 'start_time' => $start, 'end_time' => $end,
                'checked_in_at' => $in, 'checked_out_at' => $out, 'checkout_method' => $method,
            ]);
        }
    }

    private function download(User $as, array $query = self::QUERY): Spreadsheet
    {
        $response = $this->actingAs($as)->get(route('dashboard.utilization.export', $query))->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->assertStringContainsString('utilisasi-ruang_2026-11-02_2026-11-15.xlsx', $response->headers->get('Content-Disposition'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $book = IOFactory::load($path);
        unlink($path);

        return $book;
    }

    public function test_hak_akses_sama_dengan_halaman_utilisasi(): void
    {
        foreach ([User::ROLE_LAB_HEAD, User::ROLE_ADMIN, User::ROLE_LEADER] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->get(route('dashboard.utilization.export', self::QUERY))
                ->assertOk();
        }

        $this->actingAs(User::factory()->create(['role' => User::ROLE_BORROWER]))
            ->get(route('dashboard.utilization.export', self::QUERY))
            ->assertForbidden();

        auth()->logout();
        $this->get(route('dashboard.utilization.export', self::QUERY))->assertRedirect(route('login'));

        // Periode divalidasi FormRequest yang sama.
        $this->actingAs($this->labHead)->get(route('dashboard.utilization.export', ['start' => '2026-11-15', 'end' => '2026-11-02']))
            ->assertSessionHasErrors('end');
    }

    public function test_struktur_workbook_rekap_dan_sheet_per_ruang(): void
    {
        $book = $this->download($this->labHead);

        $this->assertSame(Room::count() + 2, $book->getSheetCount());
        $this->assertSame(['Rekap', 'KLS-201-A', 'TULT-0805', 'Keterangan'], $book->getSheetNames()); // nama sheet dibersihkan

        $rekap = $book->getSheetByName('Rekap');
        $this->assertStringContainsString('UTILISASI RUANG FAKULTAS REKAYASA INDUSTRI', $rekap->getCell('A1')->getValue());
        $this->assertStringContainsString('oleh Kepala Lab', $rekap->getCell('A2')->getValue());
        $this->assertSame('B5', $rekap->getFreezePane());
        $this->assertSame('A4:M6', $rekap->getAutoFilter()->getRange());

        $headers = $rekap->rangeToArray('A4:M4')[0];
        $this->assertSame(['Ruangan', 'Jenis', 'Unit', 'Kapasitas', 'Komputer'], array_slice($headers, 0, 5));
        $this->assertSame("Minggu 1\n02/11–08/11", $headers[5]);
        $this->assertSame("Minggu 2\n09/11–15/11", $headers[6]);
        $this->assertSame(['Rata-rata', 'Maks', 'Utilisasi periode', 'Sesi Maks/Minggu', 'Ghost booking', 'Kategori'], array_slice($headers, 7));

        // Baris data = jumlah ruang (termasuk ruang perawatan & 0%), lalu baris kosong & legenda.
        $this->assertSame('Kelas 201 (KLS/201:A)', $rekap->getCell('A5')->getValue());
        $this->assertSame('R1 (TULT-0805)', $rekap->getCell('A6')->getValue());
        $this->assertNull($rekap->getCell('A7')->getValue());
        $this->assertSame('Legenda warna (utilisasi aktual):', $rekap->getCell('A8')->getValue());
        $this->assertSame('-', $rekap->getCell('E5')->getValue());
        $this->assertSame(48, $rekap->getCell('E6')->getValue());
        $this->assertSame(0.0, (float) $rekap->getCell('F5')->getValue()); // ruang perawatan 0%

        $roomSheet = $book->getSheetByName('TULT-0805');
        $this->assertSame('R1 (TULT-0805)', $roomSheet->getCell('A1')->getValue());
        $this->assertSame('Minggu 1', $roomSheet->getCell('A13')->getValue());
        $this->assertSame('Periode', $roomSheet->getCell('A15')->getValue());
        $activities = collect($roomSheet->toArray())->flatten()->filter()->implode(' | ');
        $this->assertStringContainsString('Praktikum Basis Data', $activities);
        $this->assertStringContainsString('Tidak hadir', $activities);   // sudah disapu sebelum menghitung
        $this->assertStringContainsString('(otomatis)', $activities);    // check-out otomatis
        $this->assertStringContainsString('Kurang dimanfaatkan', collect($book->getSheetByName('Keterangan')->toArray())->flatten()->implode(' '));
    }

    public function test_nilai_sama_dengan_strategy_dan_halaman_serta_tersimpan_sebagai_angka_persen(): void
    {
        $book = $this->download($this->labHead);
        $rekap = $book->getSheetByName('Rekap');
        $context = app(UtilizationCalculatorContext::class);
        $now = CarbonImmutable::now();

        $week1 = $context->calculate($this->lab->fresh(), new UtilizationPeriod(CarbonImmutable::parse('2026-11-02'), CarbonImmutable::parse('2026-11-08'), $now));
        $week2 = $context->calculate($this->lab->fresh(), new UtilizationPeriod(CarbonImmutable::parse('2026-11-09'), CarbonImmutable::parse('2026-11-15'), $now));
        $this->assertGreaterThan(0, $week1->utilizationRate);

        $cell = $rekap->getCell('F6');
        $this->assertSame(DataType::TYPE_NUMERIC, $cell->getDataType());
        $this->assertEqualsWithDelta($week1->utilizationRate / 100, $cell->getValue(), 1e-9);
        $this->assertSame('0.00%', $rekap->getStyle('F6')->getNumberFormat()->getFormatCode());
        $this->assertEqualsWithDelta($week2->utilizationRate / 100, $rekap->getCell('G6')->getValue(), 1e-9);
        $this->assertEqualsWithDelta(($week1->utilizationRate + $week2->utilizationRate) / 200, $rekap->getCell('H6')->getValue(), 1e-9);
        $this->assertEqualsWithDelta(max($week1->utilizationRate, $week2->utilizationRate) / 100, $rekap->getCell('I6')->getValue(), 1e-9);

        // "Utilisasi periode" = angka halaman Laporan Utilisasi (JSON dashboard).
        $screen = collect($this->actingAs($this->labHead)->getJson(route('dashboard.utilization', self::QUERY))->json('rooms'))
            ->firstWhere('room_code', 'TULT-0805');
        $this->assertEqualsWithDelta($screen['utilization_rate'] / 100, $rekap->getCell('J6')->getValue(), 1e-9);
        $this->assertSame($screen['ghost_bookings'], $rekap->getCell('L6')->getValue());
        $this->assertSame(1, $rekap->getCell('L6')->getValue());
        $this->assertSame(3, $rekap->getCell('K6')->getValue()); // minggu 1: 1 jadwal + 2 booking check-in

        // Warna sel mengikuti ambang backend (kurang dimanfaatkan = hijau).
        $this->assertSame('C6EFCE', $rekap->getStyle('F6')->getFill()->getStartColor()->getRGB());
    }

    public function test_tidak_ada_sel_error_di_seluruh_workbook(): void
    {
        $book = $this->download($this->labHead);

        foreach ($book->getAllSheets() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    $this->assertNotSame(DataType::TYPE_ERROR, $cell->getDataType(), $sheet->getTitle() . '!' . $cell->getCoordinate());
                    $this->assertDoesNotMatchRegularExpression('/^#(REF!|DIV\/0!|VALUE!|N\/A|NAME\?)/', (string) $cell->getValue());
                    $this->assertNotSame(DataType::TYPE_FORMULA, $cell->getDataType(), 'Tidak memakai rumus');
                }
            }
        }
    }
}
