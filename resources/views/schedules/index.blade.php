{{-- Jadwal Ruangan (schedules.index) — referensi 04-mhs-jadwal / 12-pengelola-jadwal.
     Variabel dari ScheduleController@index (query ?month=YYYY-MM, ?date=YYYY-MM-DD, ?room_id= lewat ScheduleIndexRequest):
       $month         CalendarService::month(): month, start, end, totals[approved|pending],
                      weeks[][7] (date, is_today, in_month, is_past, counts[approved|pending])
       $countLabels   CalendarService::COUNT_LABELS (Disetujui / Menunggu)
       $selectedDate  tanggal detail (?date, atau hari ini di bulan berjalan, atau tanggal 1)
       $dateInput     ?string nilai ?date yang valid (isi awal "Lompat ke tanggal")
       $roomId        ?int filter ruang aktif; $calendarRooms daftar ruang (urut kode/nama) untuk filter
       $week          CalendarService::week($selectedDate, $roomId): start, end, total, days[7] (date, is_today, events)
       $eventTypes    CalendarService::TYPE_LABELS (legenda: Jadwal kuliah / Peminjaman disetujui)
       $schedules     paginator Schedule (relasi room) — tabel "Kelola jadwal" khusus pengelola/admin
       $rooms         collection Room untuk form tambah jadwal (pengelola/admin)
     Navigasi bulan, lompat tanggal, dan filter ruang memakai link + form GET (tetap jalan tanpa JavaScript);
     link bulan & tanggal mempertahankan room_id. Booking pending hanya tampil sebagai jumlah (tanpa nama/keperluan).
     Di bawah 768px grid bulan menjadi daftar tanggal yang memiliki kegiatan.
     Form tambah & kolom Aksi (Ubah / Batalkan / Hapus) hanya untuk pengelola/admin (@can SchedulePolicy).
     Nama field form = key StoreScheduleRequest: room_id, title, start_time, end_time (status otomatis "scheduled"). --}}
@extends('layouts.app')

@use('App\Services\CalendarService')
@use('App\Support\DateFormat')

@section('title', 'Jadwal Ruangan')
@section('inline_error_fields', 'room_id,title,start_time,end_time')

@php
    $canManage = auth()->user()->can('create', \App\Models\Schedule::class);
@endphp

@section('page_header')
    <x-page-header eyebrow="Kalender laboratorium" title="Jadwal ruangan." crumb="Jadwal Ruangan"
                   subtitle="Jadwal akademik dan peminjaman yang telah disetujui.">
        @can('create', \App\Models\Booking::class)
            <x-slot:actions>
                <a href="{{ route('bookings.create') }}" class="cs-btn cs-btn-primary">Ajukan Peminjaman</a>
            </x-slot:actions>
        @endcan
    </x-page-header>
@endsection

@section('content')
    @php
        $roomQuery = array_filter(['room_id' => $roomId]);
        $monthStart = $month['month'];
        $monthUrl = fn ($at) => route('schedules.index', ['month' => $at->format('Y-m')] + $roomQuery);
        $dayUrl = fn ($at) => route('schedules.index', ['date' => $at->toDateString()] + $roomQuery) . '#detail-heading';
        $selectedRoom = $calendarRooms->firstWhere('id', $roomId);
        $cells = collect($month['weeks'])->flatten(1);
        $monthHasEvents = $cells->contains(fn ($cell) => $cell['in_month'] && array_sum($cell['counts']) > 0);
        $selectedIsPast = $selectedDate->lt(now()->startOfDay());
    @endphp

    <section aria-labelledby="month-heading" class="mb-10">
        {{-- Toolbar: Hari ini, bulan sebelumnya/berikutnya, judul bulan, lompat tanggal, filter ruang, muat ulang --}}
        <div class="cs-month-toolbar cs-no-print">
            <nav class="cs-month-nav" aria-label="Navigasi bulan">
                <a href="{{ $monthUrl(now()) }}" class="cs-btn cs-btn-secondary cs-btn-sm">Hari ini</a>
                <a href="{{ $monthUrl($monthStart->copy()->subMonthNoOverflow()) }}" class="cs-btn cs-btn-ghost cs-btn-sm cs-month-arrow"
                   aria-label="Bulan sebelumnya, {{ DateFormat::monthYearLong($monthStart->copy()->subMonthNoOverflow()) }}">
                    <span aria-hidden="true">‹</span>
                </a>
                <a href="{{ $monthUrl($monthStart->copy()->addMonthNoOverflow()) }}" class="cs-btn cs-btn-ghost cs-btn-sm cs-month-arrow"
                   aria-label="Bulan berikutnya, {{ DateFormat::monthYearLong($monthStart->copy()->addMonthNoOverflow()) }}">
                    <span aria-hidden="true">›</span>
                </a>
                <h2 id="month-heading" class="cs-month-title">{{ DateFormat::monthYearLong($monthStart) }}</h2>
            </nav>

            <form method="GET" action="{{ route('schedules.index') }}" class="cs-month-filter" role="search" aria-label="Pilih tanggal dan ruang">
                <input type="hidden" name="month" value="{{ $monthStart->format('Y-m') }}">
                <div>
                    <label for="calendar-date" class="cs-form-label">Lompat ke tanggal</label>
                    <input id="calendar-date" name="date" type="date" value="{{ $dateInput }}" class="cs-form-control">
                </div>
                <div>
                    <label for="calendar-room" class="cs-form-label">Filter ruang</label>
                    <select id="calendar-room" name="room_id" class="cs-form-control">
                        <option value="">Semua ruang</option>
                        @foreach ($calendarRooms as $room)
                            <option value="{{ $room->id }}" @selected($roomId === $room->id)>{{ $room->code }} — {{ $room->name }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="cs-btn cs-btn-primary">Muat ulang</button>
            </form>
        </div>

        <p class="cs-month-summary" aria-live="polite">
            <span class="cs-month-count" data-kind="approved">{{ $month['totals']['approved'] }} {{ strtolower($countLabels['approved']) }}</span>
            <span class="cs-month-count" data-kind="pending">{{ $month['totals']['pending'] }} {{ strtolower($countLabels['pending']) }}</span>
            <span class="text-ink-soft">
                di {{ $selectedRoom ? $selectedRoom->code . ' — ' . $selectedRoom->name : 'semua ruang' }}
                · {{ DateFormat::monthYearLong($monthStart) }}
            </span>
        </p>

        {{-- Grid bulan: 7 kolom (desktop). Setiap sel = tautan ke detail tanggal tersebut. --}}
        <div class="cs-month">
            <div class="cs-month-weekdays" aria-hidden="true">
                @foreach ($month['weeks'][0] as $cell)
                    <span>{{ $cell['date']->locale('id')->isoFormat('ddd') }}</span>
                @endforeach
            </div>

            <ol class="cs-month-grid" aria-labelledby="month-heading">
                @foreach ($cells as $cell)
                    @php
                        $approved = $cell['counts']['approved'];
                        $pending = $cell['counts']['pending'];
                        $isSelected = $cell['date']->isSameDay($selectedDate);
                        $label = DateFormat::fullDate($cell['date'])
                            . ': ' . $countLabels['approved'] . ' ' . $approved
                            . ', ' . $countLabels['pending'] . ' ' . $pending
                            . ($cell['is_today'] ? ' (hari ini)' : '')
                            . ($isSelected ? ' (dipilih)' : '');
                    @endphp
                    <li class="cs-month-cell" data-in-month="{{ $cell['in_month'] ? 'true' : 'false' }}"
                        data-empty="{{ $approved + $pending > 0 ? 'false' : 'true' }}"
                        @if ($cell['is_today']) data-today="true" @endif
                        @if ($cell['is_past']) data-past="true" @endif
                        @if ($isSelected) data-selected="true" @endif>
                        <a href="{{ $dayUrl($cell['date']) }}" class="cs-month-link" aria-label="{{ $label }}"
                           @if ($cell['is_today']) aria-current="date" @endif>
                            <span class="cs-month-date">
                                <span class="cs-month-dayname">{{ DateFormat::dayName($cell['date']) }}</span>
                                <time datetime="{{ $cell['date']->toDateString() }}" class="cs-month-num">{{ $cell['date']->format('j') }}</time>
                                <span class="cs-month-dayname">{{ DateFormat::monthYear($cell['date']) }}</span>
                            </span>
                            @if ($approved > 0)
                                <span class="cs-month-count" data-kind="approved">{{ $countLabels['approved'] }}: {{ $approved }}</span>
                            @endif
                            @if ($pending > 0)
                                <span class="cs-month-count" data-kind="pending">{{ $countLabels['pending'] }}: {{ $pending }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ol>

            @unless ($monthHasEvents)
                <p class="cs-month-empty">Belum ada kegiatan pada {{ DateFormat::monthYearLong($monthStart) }}.</p>
            @endunless
        </div>
    </section>

    {{-- Detail: minggu dari tanggal terpilih (jadwal kuliah + peminjaman disetujui). Pending tidak dirinci. --}}
    <section aria-labelledby="detail-heading" class="mb-10">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h2 id="detail-heading" tabindex="-1" class="text-2xl font-extrabold text-ink focus:outline-none">
                    Kegiatan {{ DateFormat::weekRange($week['start'], $week['end']) }}
                </h2>
                <p class="text-sm text-ink-soft">
                    Tanggal terpilih: <time datetime="{{ $selectedDate->toDateString() }}">{{ DateFormat::longDate($selectedDate) }}</time>
                    · {{ now()->format('T') }} · {{ $week['total'] }} kegiatan
                </p>
            </div>
            @can('create', \App\Models\Booking::class)
                @unless ($selectedIsPast)
                    <a href="{{ route('bookings.create', ['date' => $selectedDate->toDateString()] + $roomQuery) }}" class="cs-btn cs-btn-primary">
                        Ajukan peminjaman di tanggal ini
                    </a>
                @endunless
            @endcan
        </div>

        <ul class="mb-4 flex flex-wrap gap-4 text-sm" aria-label="Keterangan warna">
            @foreach ($eventTypes as $type => $label)
                <li class="cs-calendar-legend" data-type="{{ $type }}">{{ $label }}</li>
            @endforeach
        </ul>

        <ol class="cs-calendar">
            @foreach ($week['days'] as $day)
                <li class="cs-calendar-day" @if ($day['is_today']) data-today="true" aria-current="date" @endif
                    @if ($day['date']->isSameDay($selectedDate)) data-selected="true" @endif>
                    <p class="cs-calendar-dayname">
                        {{ DateFormat::dayName($day['date']) }}
                        @if ($day['date']->isSameDay($selectedDate))<span class="sr-only"> (tanggal terpilih)</span>@endif
                    </p>
                    <p class="cs-calendar-date">
                        <time datetime="{{ $day['date']->toDateString() }}">{{ $day['date']->format('d') }}</time>
                        <span class="text-sm font-semibold text-ink-muted lg:hidden">{{ DateFormat::monthYear($day['date']) }}</span>
                    </p>

                    @forelse ($day['events'] as $event)
                        <div class="cs-calendar-event" data-type="{{ $event['type'] }}">
                            <p class="text-xs font-bold tabular-nums">{{ DateFormat::time($event['start']) }}–{{ DateFormat::time($event['end']) }}</p>
                            <p class="text-xs">{{ $event['room_name'] }}</p>
                            <p class="mt-0.5 text-sm font-semibold leading-snug">{{ $event['title'] }}</p>
                            <span class="sr-only">({{ $eventTypes[$event['type']] }})</span>
                        </div>
                    @empty
                        <p class="cs-calendar-empty">Belum ada jadwal</p>
                    @endforelse
                </li>
            @endforeach
        </ol>

        <p class="cs-alert cs-alert-info mt-6 mb-0">
            Kalender hanya merinci jadwal kuliah dan peminjaman yang disetujui; pengajuan yang menunggu persetujuan
            hanya dihitung jumlahnya. Pengajuan baru tetap melalui pemeriksaan pengelola.
        </p>
    </section>

    @if ($canManage)
    <h2 class="mb-4 text-2xl font-extrabold text-ink">Kelola jadwal</h2>
    <div class="flex flex-col gap-6 lg:flex-row lg:items-start">
        {{-- Daftar jadwal --}}
        <section aria-labelledby="schedules-heading" class="min-w-0 flex-1">
            <h2 id="schedules-heading" class="sr-only">Daftar jadwal</h2>

            <div class="cs-table-wrap cs-table-wrap-stack" role="region" aria-labelledby="schedules-heading" tabindex="0">
                <table class="cs-table cs-table-stack">
                    <caption class="sr-only">
                        Daftar jadwal ruang urut waktu mulai, halaman {{ $schedules->currentPage() }} dari {{ $schedules->lastPage() }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Kegiatan</th>
                            <th scope="col">Ruang</th>
                            <th scope="col">Hari &amp; Tanggal</th>
                            <th scope="col">Waktu</th>
                            <th scope="col">Status</th>
                            @if ($canManage)
                                <th scope="col">Tindakan</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($schedules as $schedule)
                            <tr>
                                <th scope="row"><span class="font-medium text-ink">{{ $schedule->title }}</span></th>
                                <td data-label="Ruang">
                                    <span class="block text-ink">{{ $schedule->room?->name }}</span>
                                    <span class="cs-code">{{ $schedule->room?->code }}</span>
                                </td>
                                <td data-label="Hari & Tanggal" class="cs-cell-nowrap">
                                    <time datetime="{{ $schedule->start_time->toDateString() }}">{{ DateFormat::longDate($schedule->start_time) }}</time>
                                </td>
                                <td data-label="Waktu" class="cs-cell-nowrap tabular-nums">
                                    <time datetime="{{ $schedule->start_time->toIso8601String() }}">{{ DateFormat::time($schedule->start_time) }}</time>
                                    –
                                    <time datetime="{{ $schedule->end_time->toIso8601String() }}">{{ DateFormat::time($schedule->end_time) }}</time> {{ $schedule->end_time->format('T') }}
                                    @unless ($schedule->start_time->isSameDay($schedule->end_time))
                                        <span class="block text-xs text-ink-muted">s/d {{ DateFormat::date($schedule->end_time) }}</span>
                                    @endunless
                                </td>
                                <td data-label="Status"><x-status-badge :status="$schedule->status" /></td>
                                @if ($canManage)
                                    <td data-label="Tindakan">
                                        <div class="cs-actions">
                                            <a href="{{ route('schedules.edit', $schedule) }}" class="cs-btn cs-btn-secondary cs-btn-sm">
                                                Ubah<span class="sr-only"> {{ $schedule->title }}</span>
                                            </a>
                                            @if ($schedule->status !== \App\Services\ScheduleService::STATUS_CANCELLED)
                                                <x-route-form route="schedules.cancel" :params="$schedule" confirm="Batalkan jadwal {{ $schedule->title }}? Jam terjadwal ruang akan berkurang.">
                                                    <button type="submit" class="cs-btn cs-btn-ghost cs-btn-sm">Batalkan</button>
                                                </x-route-form>
                                            @endif
                                            <x-route-form route="schedules.destroy" :params="$schedule" confirm="Hapus jadwal {{ $schedule->title }}? Tindakan ini tidak dapat dibatalkan.">
                                                <button type="submit" class="cs-btn cs-btn-danger cs-btn-sm">Hapus</button>
                                            </x-route-form>
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $canManage ? 6 : 5 }}">
                                    <div class="cs-empty-state">
                                        <p class="cs-empty-state-title">Belum ada jadwal.</p>
                                        <p class="mt-1">Jadwal resmi perkuliahan dan praktikum akan muncul di sini dan dihitung sebagai jam terjadwal ruang.</p>
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $schedules->links() }}
            </div>
        </section>

        {{-- Sidebar: form tambah jadwal (pengelola/admin) --}}
        @if ($canManage)
            <aside aria-labelledby="schedule-form-heading" class="w-full shrink-0 lg:w-80">
                <form method="POST" action="{{ route('schedules.store') }}" class="cs-card cs-card-body space-y-4" data-cs-validate>
                    @csrf
                    <h2 id="schedule-form-heading" class="cs-section-title">Tambah Jadwal</h2>

                    @include('schedules.partials.form', ['schedule' => null])

                    <button type="submit" class="cs-btn cs-btn-primary w-full">Simpan Jadwal</button>
                </form>
            </aside>
        @endif
    </div>
    @endif
@endsection
