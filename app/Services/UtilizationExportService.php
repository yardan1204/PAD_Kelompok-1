<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Strategies\UtilizationCalculatorContext;
use App\Support\DateFormat;
use App\Support\OperatingHours;
use App\Support\Utilization\UtilizationNotes;
use App\Support\Utilization\UtilizationPeriod;
use App\Support\Utilization\UtilizationResult;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Ekspor Laporan Utilisasi ke XLSX (GET dashboard.utilization.export).
 *
 * Angka dihitung oleh UtilizationCalculatorContext / Strategy yang sama dengan dashboard, setelah
 * BookingStatusSweeper (ghost & check-out otomatis) dijalankan. Periode dibagi per minggu (Senin–Minggu,
 * dipotong ke batas periode) dengan batas "sekarang" yang sama; minggu yang belum berjalan dikosongkan.
 * Ruang dimuat sekali beserta booking & jadwal periode (eager load), lalu Strategy memakai relasi yang
 * sudah dimuat (tanpa N+1). Workbook: "Rekap", satu sheet per ruang, dan "Keterangan". Nilai ditulis
 * sebagai angka hasil hitung (persen = pecahan berformat 0.00%), tanpa rumus.
 */
class UtilizationExportService
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    // Warna sel per kategori (ambang dari AbstractUtilizationStrategy lewat UtilizationNotes::categoryFor).
    private const FILLS = [
        UtilizationResult::CATEGORY_UNDERUTILIZED => 'C6EFCE', // hijau
        UtilizationResult::CATEGORY_NORMAL => 'FFEB9C',        // kuning
        UtilizationResult::CATEGORY_OVERUTILIZED => 'FFC7CE',  // merah
    ];

    private const HEADER_FILL = 'DCE6F1';
    private const PERCENT = '0.00%';
    private const REKAP_HEADER_ROW = 4;

    public function __construct(
        private readonly UtilizationCalculatorContext $calculator,
        private readonly BookingStatusSweeper $sweeper,
    ) {
    }

    public function filename(UtilizationPeriod $period): string
    {
        return sprintf('utilisasi-ruang_%s_%s.xlsx', $period->start->toDateString(), $period->end->toDateString());
    }

    /**
     * Data ekspor: minggu-minggu periode dan, per ruang, hasil periode penuh (sama dengan layar), hasil per
     * minggu, serta jumlah sesi terpakai per minggu.
     *
     * @return array{weeks: list<UtilizationPeriod>, rows: Collection<int, array{room: Room, whole: UtilizationResult,
     *               weekly: list<UtilizationResult>, sessions: list<int>}>}
     */
    public function data(UtilizationPeriod $period): array
    {
        $this->sweeper->sweep();

        $weeks = $this->weeks($period);
        $within = fn ($query) => $query
            ->where('start_time', '<=', $period->end)
            ->where('end_time', '>=', $period->start)
            ->orderBy('start_time');

        $rooms = Room::with([
            'academicUnit',
            'facilities',
            'bookings' => fn ($query) => $within($query)->with('user'),
            'schedules' => $within,
        ])->orderBy('code')->get();

        $rows = $rooms->map(fn (Room $room) => [
            'room' => $room,
            'whole' => $this->calculator->calculate($room, $period),
            'weekly' => array_map(fn (UtilizationPeriod $week) => $this->calculator->calculate($room, $week), $weeks),
            'sessions' => array_map(fn (UtilizationPeriod $week) => $this->sessions($room, $week), $weeks),
        ]);

        return ['weeks' => $weeks, 'rows' => $rows];
    }

    public function workbook(UtilizationPeriod $period, User $downloadedBy): Spreadsheet
    {
        $data = $this->data($period);
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator((string) $downloadedBy->name)
            ->setTitle('Utilisasi ruang ' . $period->start->toDateString() . ' s.d. ' . $period->end->toDateString());

        $this->fillRekap($spreadsheet->getActiveSheet(), $period, $data, $downloadedBy);

        $usedTitles = ['Rekap', 'Keterangan'];
        foreach ($data['rows'] as $row) {
            $sheet = $spreadsheet->createSheet();
            $sheet->setTitle($this->sheetTitle((string) $row['room']->code, $usedTitles));
            $this->fillRoomSheet($sheet, $period, $data['weeks'], $row);
        }

        $this->fillNotes($spreadsheet->createSheet()->setTitle('Keterangan'));
        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /** Minggu Senin–Minggu yang dipotong ke batas periode, dengan batas "sekarang" periode. */
    private function weeks(UtilizationPeriod $period): array
    {
        $weeks = [];

        for ($start = $period->start; $start->lte($period->end); $start = $start->startOfWeek()->addWeek()) {
            $end = $start->endOfWeek()->min($period->end);
            $weeks[] = new UtilizationPeriod($start, $end, $period->asOf);
        }

        return $weeks;
    }

    /** Sesi terpakai dalam minggu = jadwal kuliah (tidak dibatalkan) + booking yang check-in, menurut waktu mulai. */
    private function sessions(Room $room, UtilizationPeriod $week): int
    {
        $inWeek = fn (CarbonInterface $at) => $at->between($week->start, $week->end);

        return $room->schedules->filter(fn (Schedule $s) => $s->status !== 'cancelled' && $inWeek($s->start_time))->count()
            + $room->bookings->filter(fn (Booking $b) => $b->checked_in_at !== null && $inWeek($b->start_time))->count();
    }

    private function fillRekap(Worksheet $sheet, UtilizationPeriod $period, array $data, User $user): void
    {
        $sheet->setTitle('Rekap');
        $weeks = $data['weeks'];
        $headerRow = self::REKAP_HEADER_ROW;

        $headers = ['Ruangan', 'Jenis', 'Unit', 'Kapasitas', 'Komputer'];
        foreach ($weeks as $i => $week) {
            $headers[] = 'Minggu ' . ($i + 1) . "\n" . $week->start->format('d/m') . '–' . $week->end->format('d/m');
        }
        array_push($headers, 'Rata-rata', 'Maks', 'Utilisasi periode', 'Sesi Maks/Minggu', 'Ghost booking', 'Kategori');
        $lastCol = Coordinate::stringFromColumnIndex(count($headers));

        $units = $data['rows']->map(fn ($row) => $row['room']->academicUnit?->name)->filter()->unique();
        $sheet->setCellValue('A1', sprintf(
            'UTILISASI RUANG %s · %s–%s',
            mb_strtoupper($units->count() === 1 ? $units->first() : 'semua unit'),
            DateFormat::date($period->start),
            DateFormat::date($period->end)
        ));
        $sheet->setCellValue('A2', sprintf('Diunduh %s oleh %s', DateFormat::dateTime(now()), $user->name));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A2')->getFont()->setItalic(true);

        $sheet->fromArray($headers, null, 'A' . $headerRow);
        $this->styleHeader($sheet, "A{$headerRow}:{$lastCol}{$headerRow}");
        $sheet->getRowDimension($headerRow)->setRowHeight(32);

        $firstWeekCol = 6;
        $row = $headerRow;
        foreach ($data['rows'] as $item) {
            $row++;
            /** @var Room $room */
            $room = $item['room'];
            $computers = $room->computerCount();
            $values = [
                "{$room->name} ({$room->code})",
                $room->typeLabel(),
                (string) $room->academicUnit?->name,
                $room->getCapacity(),
                $computers > 0 ? $computers : '-',
            ];
            $sheet->fromArray($values, null, "A{$row}");

            $rates = [];
            foreach ($item['weekly'] as $i => $result) {
                $col = Coordinate::stringFromColumnIndex($firstWeekCol + $i);
                if ($result->availableHours > 0) {
                    $rates[] = $result->utilizationRate;
                    $this->writeRate($sheet, "{$col}{$row}", $result->utilizationRate);
                }
            }

            $col = $firstWeekCol + count($weeks);
            $average = $rates ? array_sum($rates) / count($rates) : null;
            $this->writeRate($sheet, Coordinate::stringFromColumnIndex($col) . $row, $average);
            $this->writeRate($sheet, Coordinate::stringFromColumnIndex($col + 1) . $row, $rates ? max($rates) : null);
            $this->writeRate($sheet, Coordinate::stringFromColumnIndex($col + 2) . $row, $item['whole']->utilizationRate);
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($col + 3) . $row, max([0, ...$item['sessions']]));
            $sheet->setCellValue(Coordinate::stringFromColumnIndex($col + 4) . $row, $item['whole']->ghostBookings);
            $sheet->setCellValue(
                Coordinate::stringFromColumnIndex($col + 5) . $row,
                UtilizationResult::CATEGORY_LABELS[$item['whole']->category] ?? $item['whole']->category
            );
        }

        $lastRow = max($row, $headerRow);
        $sheet->getStyle("A{$headerRow}:{$lastCol}{$lastRow}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $sheet->freezePane('B' . ($headerRow + 1));
        $sheet->setAutoFilter("A{$headerRow}:{$lastCol}{$lastRow}");

        // Legenda warna di bawah tabel.
        $legend = $lastRow + 2;
        $sheet->setCellValue("A{$legend}", 'Legenda warna (utilisasi aktual):');
        $sheet->getStyle("A{$legend}")->getFont()->setBold(true);
        foreach (UtilizationNotes::categoryRules() as $category => $rule) {
            $legend++;
            $sheet->setCellValue("A{$legend}", UtilizationResult::CATEGORY_LABELS[$category]);
            $sheet->setCellValue("B{$legend}", $rule);
            $this->fill($sheet, "A{$legend}", self::FILLS[$category]);
        }
        $sheet->setCellValue('A' . ($legend + 1), 'Sel minggu kosong = minggu belum berjalan (jam tersedia 0). Utilisasi periode = angka di halaman Laporan Utilisasi.');

        foreach (range(1, count($headers)) as $index) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
        }
    }

    /**
     * @param list<UtilizationPeriod> $weeks
     * @param array{room: Room, whole: UtilizationResult, weekly: list<UtilizationResult>, sessions: list<int>} $item
     */
    private function fillRoomSheet(Worksheet $sheet, UtilizationPeriod $period, array $weeks, array $item): void
    {
        $room = $item['room'];
        $computers = $room->computerCount();

        $sheet->setCellValue('A1', "{$room->name} ({$room->code})");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $identity = [
            ['Jenis', $room->typeLabel()],
            ['Unit', (string) $room->academicUnit?->name],
            ['Gedung / lantai', trim($room->building . ' · lantai ' . $room->floor, ' ·')],
            ['Kapasitas', $room->getCapacity()],
            ['Komputer', $computers > 0 ? $computers : '-'],
            ['Status ruang', Room::LIVE_STATUS_LABELS[$room->getStatus()] ?? $room->getStatus()],
            ['Periode', DateFormat::date($period->start) . ' – ' . DateFormat::date($period->end)],
            ['Kategori periode', UtilizationResult::CATEGORY_LABELS[$item['whole']->category] ?? $item['whole']->category],
        ];
        $sheet->fromArray($identity, null, 'A3');
        $sheet->getStyle('A3:A10')->getFont()->setBold(true);

        $start = 12;
        $headers = ['Minggu', 'Rentang', 'Jam tersedia', 'Jam terjadwal', 'Jam aktual', 'Utilisasi terjadwal',
            'Utilisasi aktual', 'Booking disetujui', 'Ghost', 'Ghost rate'];
        $sheet->fromArray($headers, null, "A{$start}");
        $this->styleHeader($sheet, "A{$start}:J{$start}");

        $row = $start;
        foreach ($item['weekly'] as $i => $result) {
            $row++;
            $this->weekRow($sheet, $row, 'Minggu ' . ($i + 1), $weeks[$i], $result);
        }
        $row++;
        $this->weekRow($sheet, $row, 'Periode', $period, $item['whole']);
        $sheet->getStyle("A{$row}:J{$row}")->getFont()->setBold(true);
        $sheet->getStyle("A{$start}:J{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Daftar kegiatan pada periode.
        $row += 2;
        $sheet->setCellValue("A{$row}", 'Kegiatan pada periode');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        $row++;
        $sheet->fromArray(['Tanggal', 'Jam', 'Jenis', 'Keperluan', 'Peminjam', 'Status', 'Check-in', 'Check-out'], null, "A{$row}");
        $this->styleHeader($sheet, "A{$row}:H{$row}");
        $first = $row;

        foreach ($this->activities($room) as $activity) {
            $row++;
            $sheet->setCellValue("A{$row}", ExcelDate::PHPToExcel($activity['start']->toDateTime()));
            $sheet->getStyle("A{$row}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $sheet->fromArray([
                $activity['start']->format('H.i') . '–' . $activity['end']->format('H.i'),
                $activity['type'], $activity['purpose'], $activity['by'], $activity['status'],
            ], null, "B{$row}");
            $this->writeDateTime($sheet, "G{$row}", $activity['checked_in_at']);
            $this->writeDateTime($sheet, "H{$row}", $activity['checked_out_at'], $activity['auto'] ? ' (otomatis)' : '');
        }
        if ($row === $first) {
            $sheet->setCellValue('A' . ($row + 1), 'Tidak ada kegiatan pada periode ini.');
        } else {
            $sheet->getStyle("A{$first}:H{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        }

        foreach (range('A', 'J') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private function weekRow(Worksheet $sheet, int $row, string $label, UtilizationPeriod $week, UtilizationResult $result): void
    {
        $sheet->fromArray([
            $label,
            $week->start->format('d/m/Y') . ' – ' . $week->end->format('d/m/Y'),
            $result->availableHours,
            $result->scheduledHours,
            $result->actualHours,
        ], null, "A{$row}");
        $sheet->getStyle("C{$row}:E{$row}")->getNumberFormat()->setFormatCode('0.00');
        $started = $result->availableHours > 0;
        $this->writeRate($sheet, "F{$row}", $started ? $result->scheduledRate : null, false);
        $this->writeRate($sheet, "G{$row}", $started ? $result->utilizationRate : null);
        $sheet->setCellValue("H{$row}", $result->approvedBookings);
        $sheet->setCellValue("I{$row}", $result->ghostBookings);
        $this->writeRate($sheet, "J{$row}", $result->ghostRate, false);
    }

    /** @return Collection<int, array<string, mixed>> jadwal & peminjaman ruang pada periode, urut waktu mulai */
    private function activities(Room $room): Collection
    {
        $schedules = $room->schedules->map(fn (Schedule $s) => [
            'start' => $s->start_time,
            'end' => $s->end_time,
            'type' => CalendarService::TYPE_LABELS[CalendarService::TYPE_SCHEDULE],
            'purpose' => (string) $s->title,
            'by' => '-',
            'status' => Schedule::STATUS_LABELS[$s->status] ?? (string) $s->status,
            'checked_in_at' => null,
            'checked_out_at' => null,
            'auto' => false,
        ]);
        $bookings = $room->bookings->map(fn (Booking $b) => [
            'start' => $b->start_time,
            'end' => $b->end_time,
            'type' => 'Peminjaman',
            'purpose' => (string) $b->purpose,
            'by' => (string) ($b->requester_name ?? $b->user?->name ?? '-'),
            'status' => Booking::STATUS_LABELS[$b->getStatus()] ?? $b->getStatus(),
            'checked_in_at' => $b->checked_in_at,
            'checked_out_at' => $b->checked_out_at,
            'auto' => $b->isAutoCheckedOut(),
        ]);

        return $schedules->concat($bookings)->sortBy(fn (array $a) => $a['start']->getTimestamp())->values();
    }

    private function fillNotes(Worksheet $sheet): void
    {
        $sheet->setCellValue('A1', 'Keterangan metrik utilisasi');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $row = 3;
        $sheet->setCellValue("A{$row}", 'Kategori');
        $sheet->setCellValue("B{$row}", 'Aturan');
        $this->styleHeader($sheet, "A{$row}:B{$row}");
        foreach (UtilizationNotes::categoryRules() as $category => $rule) {
            $row++;
            $sheet->setCellValue("A{$row}", UtilizationResult::CATEGORY_LABELS[$category]);
            $sheet->setCellValue("B{$row}", $rule);
            $this->fill($sheet, "A{$row}", self::FILLS[$category]);
        }

        $row += 2;
        $sheet->setCellValue("A{$row}", 'Metrik');
        $sheet->setCellValue("B{$row}", 'Definisi');
        $this->styleHeader($sheet, "A{$row}:B{$row}");
        foreach ([
            'Jam tersedia' => 'Jam operasional ' . OperatingHours::label() . ' pada hari operasional ('
                . OperatingHours::daysLabel() . ') dalam periode/minggu yang sudah berlalu.',
            'Jam terjadwal' => 'Jam jadwal kuliah (tidak dibatalkan) + jam peminjaman disetujui di dalam jam operasional.',
            'Jam aktual' => 'Durasi check-in sampai check-out di dalam jam operasional.',
            'Utilisasi terjadwal' => 'Jam terjadwal / jam tersedia.',
            'Utilisasi aktual' => 'Rumus Strategy per jenis ruang (dasar: jam aktual / jam tersedia); menentukan kategori dan warna.',
            'Booking disetujui' => 'Peminjaman berstatus disetujui, check-in, selesai, atau tidak hadir pada periode.',
            'Ghost' => 'Peminjaman disetujui yang tidak check-in sampai batas toleransi (status Tidak hadir).',
            'Ghost rate' => 'Ghost / booking disetujui.',
            'Sesi Maks/Minggu' => 'Jumlah sesi terpakai (jadwal kuliah + peminjaman yang check-in) terbanyak dalam satu minggu.',
            'Check-out (otomatis)' => 'Peminjaman yang tidak check-out ditutup sistem pada waktu selesainya.',
        ] as $metric => $definition) {
            $row++;
            $sheet->setCellValue("A{$row}", $metric);
            $sheet->setCellValue("B{$row}", $definition);
        }

        $row += 2;
        $sheet->setCellValue("A{$row}", 'Cara membaca angka');
        $sheet->getStyle("A{$row}")->getFont()->setBold(true);
        foreach (UtilizationNotes::methodology() as $note) {
            $row++;
            $sheet->setCellValue("A{$row}", '• ' . $note);
        }

        $sheet->getColumnDimension('A')->setAutoSize(true);
        $sheet->getColumnDimension('B')->setWidth(100);
    }

    /** Persen (0–100) ditulis sebagai pecahan berformat 0.00%; null = sel kosong. */
    private function writeRate(Worksheet $sheet, string $cell, ?float $rate, bool $colored = true): void
    {
        if ($rate === null) {
            return;
        }
        $sheet->setCellValue($cell, round($rate / 100, 6));
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(self::PERCENT);
        if ($colored) {
            $this->fill($sheet, $cell, self::FILLS[UtilizationNotes::categoryFor($rate)]);
        }
    }

    private function writeDateTime(Worksheet $sheet, string $cell, ?CarbonInterface $at, string $suffix = ''): void
    {
        if ($at === null) {
            $sheet->setCellValue($cell, '-');

            return;
        }
        if ($suffix !== '') {
            $sheet->setCellValue($cell, $at->format('d/m/Y H.i') . $suffix);

            return;
        }
        $sheet->setCellValue($cell, ExcelDate::PHPToExcel($at->toDateTime()));
        $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true);
        $style->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_CENTER)->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $this->fill($sheet, $range, self::HEADER_FILL);
    }

    private function fill(Worksheet $sheet, string $range, string $rgb): void
    {
        $sheet->getStyle($range)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($rgb);
    }

    /** Nama sheet dari kode ruang: tanpa []:*?/\, maks. 31 karakter, unik. */
    private function sheetTitle(string $code, array &$used): string
    {
        $base = mb_substr(trim(preg_replace('/[\[\]:*?\/\\\\]/', '-', $code) ?: 'Ruang'), 0, 31);
        $title = $base;
        for ($n = 2; in_array(mb_strtolower($title), array_map('mb_strtolower', $used), true); $n++) {
            $title = mb_substr($base, 0, 31 - strlen("~{$n}")) . "~{$n}";
        }
        $used[] = $title;

        return $title;
    }
}
