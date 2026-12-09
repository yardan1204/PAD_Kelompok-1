{{-- Grid jam per slot 30 menit untuk minggu yang memuat tanggal terpilih (schedules.index?…&date=YYYY-MM-DD#grid).
     Variabel:
       $week          CalendarService::weekSlots(): start, end, selected, week_number, occupancy, times, days, grid
       $selectedRoom  Room terpilih;  $roomLabel "KODE — Nama"
       $canBook       user boleh mengajukan & ruang bukan perawatan (sel tersedia menjadi tautan ke bookings.create)
     Desktop: <table> (baris = jam, kolom = Senin–Minggu). < 768px: hanya hari terpilih sebagai daftar slot vertikal
     + tautan hari sebelumnya/berikutnya. Status selalu ditulis sebagai teks (bukan hanya warna). Pengajuan orang
     lain hanya "Diajukan" tanpa nama/keperluan. Navigasi lewat query string agar bisa dibagikan & Back berfungsi. --}}
@use('App\Services\CalendarService')
@use('App\Support\DateFormat')
@use('App\Support\OperatingHours')

@php
    $slotLabels = CalendarService::SLOT_LABELS;
    $selected = $week['selected'];
    $occupancy = number_format($week['occupancy'], 1, ',', '.') . '%';
    $gridUrl = fn ($date) => route('schedules.index', [
        'month' => $date->format('Y-m'), 'room_id' => $selectedRoom->id, 'date' => $date->toDateString(),
    ]) . '#grid';
    $bookUrl = fn (string $key, string $time) => route('bookings.create', [
        'room_id' => $selectedRoom->id, 'date' => $key, 'start' => $time,
    ]);
    // Jam selesai sel gabungan (rowspan) = jam selesai slot terakhir yang ditutupnya.
    $cellEnd = fn (array $cells, int $index) => $cells[$index + max(1, $cells[$index]['rowspan']) - 1]['end'];
    $statusText = function (array $cell) use ($slotLabels) {
        $text = match ($cell['state']) {
            CalendarService::SLOT_BOOKING => $cell['booking_status'] === \App\Models\Booking::STATUS_CHECKED_IN
                ? 'Peminjaman berlangsung' : $slotLabels[CalendarService::SLOT_BOOKING],
            default => $slotLabels[$cell['state']],
        };

        return $text . ($cell['past'] && $cell['state'] !== CalendarService::SLOT_CLOSED ? ' · ' . mb_strtolower(CalendarService::SLOT_PAST_LABEL) : '');
    };
@endphp

<section id="grid" class="cs-week-grid-section mb-10" tabindex="-1" aria-labelledby="grid-heading">
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 id="grid-heading" class="cs-section-title">Minggu ke-{{ $week['week_number'] }} · Okupansi {{ $occupancy }}</h2>
            <p class="text-sm text-ink-soft">
                {{ $roomLabel }} · {{ DateFormat::weekRange($week['start'], $week['end']) }} · slot {{ OperatingHours::slotMinutes() }} menit,
                {{ OperatingHours::label() }} {{ now()->format('T') }}
            </p>
        </div>
        <nav class="cs-actions" aria-label="Pindah minggu">
            <a href="{{ $gridUrl($selected->subWeek()) }}" class="cs-btn cs-btn-secondary cs-btn-sm">‹ Minggu sebelumnya</a>
            <a href="{{ $gridUrl($selected->addWeek()) }}" class="cs-btn cs-btn-secondary cs-btn-sm">Minggu berikutnya ›</a>
        </nav>
    </div>

    <ul class="cs-slot-legend" aria-label="Keterangan warna grid">
        @foreach ([CalendarService::SLOT_AVAILABLE, CalendarService::SLOT_SCHEDULE, CalendarService::SLOT_BOOKING, CalendarService::SLOT_PENDING, CalendarService::SLOT_CLOSED] as $state)
            <li><span class="cs-slot-swatch" data-state="{{ $state }}" aria-hidden="true"></span>{{ $slotLabels[$state] }}</li>
        @endforeach
        <li><span class="cs-slot-swatch" data-past="true" aria-hidden="true"></span>{{ CalendarService::SLOT_PAST_LABEL }}</li>
    </ul>
    <p class="cs-form-hint mb-3">
        Okupansi = jam terjadwal (jadwal kuliah + peminjaman disetujui) dibanding jam tersedia minggu ini, sama dengan Laporan Utilisasi.
        @if ($canBook) Pilih slot tersedia untuk mengajukan peminjaman. Slot berlabel "Diajukan" masih bisa diajukan, tetapi bisa ditolak bila pengajuan lain disetujui lebih dulu. @endif
    </p>

    {{-- Desktop: tabel satu minggu --}}
    <div class="cs-table-wrap hidden md:block" role="region" aria-labelledby="grid-heading" tabindex="0">
        <table class="cs-week-grid">
            <caption class="sr-only">
                Grid jam {{ $roomLabel }}, minggu ke-{{ $week['week_number'] }} ({{ DateFormat::weekRange($week['start'], $week['end']) }}),
                okupansi {{ $occupancy }}. Baris = jam mulai slot, kolom = hari. Tanggal terpilih: {{ DateFormat::fullDate($selected) }}.
            </caption>
            <thead>
                <tr>
                    <th scope="col" class="cs-week-grid-time">Jam</th>
                    @foreach ($week['days'] as $day)
                        <th scope="col" @if ($day['selected']) data-selected="true" aria-current="date" @endif @if ($day['closed']) data-closed="true" @endif>
                            <a href="{{ $gridUrl($day['date']) }}" class="cs-week-grid-day">
                                <span class="block">{{ DateFormat::dayName($day['date']) }}</span>
                                <span class="block text-xs font-normal">{{ $day['date']->locale('id')->isoFormat('D MMM') }}</span>
                            </a>
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($week['times'] as $i => $time)
                    <tr>
                        <th scope="row" class="cs-week-grid-time">{{ str_replace(':', '.', $time) }}</th>
                        @foreach ($week['days'] as $day)
                            @php
                                $cells = $week['grid'][$day['key']];
                                $cell = $cells[$i];
                            @endphp
                            @if ($cell['rowspan'] > 0)
                                <td rowspan="{{ $cell['rowspan'] }}" class="cs-slot" data-state="{{ $cell['state'] }}"
                                    @if ($cell['past']) data-past="true" @endif @if ($day['selected']) data-selected="true" @endif>
                                    @include('schedules.partials.slot-cell', [
                                        'cell' => $cell, 'day' => $day, 'end' => $cellEnd($cells, $i),
                                        'status' => $statusText($cell), 'bookUrl' => $bookUrl, 'canBook' => $canBook,
                                    ])
                                </td>
                            @endif
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{-- Ponsel: daftar slot hari terpilih --}}
    @php
        $dayInfo = collect($week['days'])->firstWhere('selected', true);
        $dayCells = $week['grid'][$selected->toDateString()];
    @endphp
    <div class="md:hidden">
        <nav class="mb-3 flex items-center justify-between gap-2" aria-label="Pindah hari">
            <a href="{{ $gridUrl($selected->subDay()) }}" class="cs-btn cs-btn-secondary cs-btn-sm">‹ Sebelumnya</a>
            <span class="text-sm font-bold text-ink">{{ DateFormat::longDate($selected) }}</span>
            <a href="{{ $gridUrl($selected->addDay()) }}" class="cs-btn cs-btn-secondary cs-btn-sm">Berikutnya ›</a>
        </nav>
        <ol class="cs-day-slots" aria-label="Slot {{ DateFormat::fullDate($selected) }} di {{ $roomLabel }}">
            @foreach ($dayCells as $i => $cell)
                @if ($cell['rowspan'] > 0)
                    <li class="cs-slot" data-state="{{ $cell['state'] }}" @if ($cell['past']) data-past="true" @endif>
                        @include('schedules.partials.slot-cell', [
                            'cell' => $cell, 'day' => $dayInfo, 'end' => $cellEnd($dayCells, $i),
                            'status' => $statusText($cell), 'bookUrl' => $bookUrl, 'canBook' => $canBook, 'withTime' => true,
                        ])
                    </li>
                @endif
            @endforeach
        </ol>
    </div>

    <p class="cs-alert cs-alert-info mt-6 mb-0">
        Pengajuan yang menunggu persetujuan hanya ditandai "Diajukan" tanpa nama atau keperluan peminjam.
        Pengajuan baru tetap melalui pemeriksaan pengelola.
    </p>
</section>
