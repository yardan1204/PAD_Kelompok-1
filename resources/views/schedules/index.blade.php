{{-- Jadwal Ruangan (schedules.index) — referensi 04-mhs-jadwal / 12-pengelola-jadwal.
     Variabel dari ScheduleController@index (query ?month=YYYY-MM & ?room_id= lewat ScheduleIndexRequest;
     tanpa JS dropdown terkirim sebagai ?m=&y= lalu digabung server; parameter lama ?date diabaikan):
       $month          awal bulan yang ditampilkan (judul kalender, bukan kontrol)
       $monthNames     DateFormat::monthNames() [1..12 => nama bulan] untuk dropdown Bulan
       $years          CalendarService::yearRange(): tahun data paling awal s.d. tahun ini + 1 (dropdown Tahun)
       $calendarRooms  ruang urut kode/nama (combobox "Ruang"; ruang perawatan diberi tanda "sedang perawatan")
       $selectedRoom   ?Room terpilih. Null -> empty state "Pilih ruang untuk melihat jadwalnya." tanpa hitungan.
       $calendar       ?CalendarService::month($month, room): start, end, totals[approved|pending],
                       weeks[][7] (date, is_today, in_month, is_past, counts[approved|pending]) — hanya bila ada ruang
       $dayEvents      [Y-m-d => kegiatan disetujui ruang itu] untuk detail tanggal (#hari-YYYY-MM-DD, CSS :target)
       $countLabels    CalendarService::COUNT_LABELS (Disetujui / Menunggu); $eventTypes TYPE_LABELS (legenda)
       $schedules      paginator Schedule (relasi room) — tabel "Kelola jadwal" khusus pengelola/admin
       $rooms          collection Room untuk form tambah jadwal (pengelola/admin)
     Bulan, Tahun, dan Ruang diterapkan otomatis saat diubah (data-auto-submit + navigasi SPA berskeleton);
     tombol "Tampilkan" hanya di <noscript>. Booking pending hanya tampil sebagai jumlah (tanpa nama/keperluan).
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
        $roomLabel = $selectedRoom ? $selectedRoom->code . ' — ' . $selectedRoom->name : null;
        $cells = $calendar ? collect($calendar['weeks'])->flatten(1) : collect();
        $monthHasEvents = $cells->contains(fn ($cell) => $cell['in_month'] && array_sum($cell['counts']) > 0);
        $canBook = auth()->user()->can('create', \App\Models\Booking::class);
        $maintenanceMark = ' · sedang ' . mb_strtolower(\App\Models\Room::LIVE_STATUS_LABELS[\App\Models\Room::LIVE_MAINTENANCE]);
        // Sel di luar bulan aktif membuka bulan tanggal itu (ruang tetap), lalu detail tanggalnya.
        $cellUrl = fn ($cell) => ($cell['in_month'] ? '' : route('schedules.index', [
            'month' => $cell['date']->format('Y-m'), 'room_id' => $selectedRoom->id,
        ])) . '#hari-' . $cell['date']->toDateString();
    @endphp

    <section aria-labelledby="month-heading" class="mb-10">
        {{-- Toolbar: judul bulan + dropdown Bulan, Tahun, Ruang (diterapkan otomatis) --}}
        <div class="cs-month-toolbar cs-no-print">
            <h2 id="month-heading" class="cs-month-title" tabindex="-1">{{ DateFormat::monthYearLong($month) }}</h2>

            <form id="calendar-filter" method="GET" action="{{ route('schedules.index') }}" class="cs-month-filter"
                  aria-label="Pilih bulan, tahun, dan ruang" data-spa-submit data-month-form>
                <div>
                    <label for="calendar-month" class="cs-form-label">Bulan</label>
                    <select id="calendar-month" name="m" class="cs-form-control" data-auto-submit aria-describedby="calendar-hint">
                        @foreach ($monthNames as $number => $name)
                            <option value="{{ $number }}" @selected($month->month === $number)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="calendar-year" class="cs-form-label">Tahun</label>
                    <select id="calendar-year" name="y" class="cs-form-control" data-auto-submit aria-describedby="calendar-hint">
                        @foreach ($years as $year)
                            <option value="{{ $year }}" @selected($month->year === $year)>{{ $year }}</option>
                        @endforeach
                    </select>
                </div>
                <x-search-combobox id="calendar-room-search" label="Ruang" source="select" select="calendar-room"
                                   :min-chars="0" placeholder="— Pilih ruang —">
                    <select id="calendar-room" name="room_id" class="cs-form-control" data-auto-submit aria-describedby="calendar-hint">
                        <option value="" data-label="">— Pilih ruang —</option>
                        @foreach ($calendarRooms as $room)
                            <option value="{{ $room->id }}" data-label="{{ $room->code }} — {{ $room->name }}"
                                    @selected($selectedRoom?->id === $room->id)>
                                {{ $room->code }} — {{ $room->name }}{{ $room->getStatus() === \App\Models\Room::LIVE_MAINTENANCE ? $maintenanceMark : '' }}
                            </option>
                        @endforeach
                    </select>
                </x-search-combobox>
                <noscript><button type="submit" class="cs-btn cs-btn-primary">Tampilkan</button></noscript>
            </form>
        </div>
        <p id="calendar-hint" class="cs-form-hint mb-4 cs-no-print">Kalender diperbarui otomatis saat pilihan diubah.</p>
        {{-- Diumumkan (aria-live global) setelah kalender dimuat ulang lewat navigasi SPA. --}}
        <p class="sr-only" data-spa-announce>
            Kalender {{ DateFormat::monthYearLong($month) }}{{ $roomLabel ? ' untuk ' . $roomLabel : ', belum ada ruang terpilih' }}.
        </p>

        @if (! $selectedRoom)
            <div class="cs-card">
                <x-empty-state title="Pilih ruang untuk melihat jadwalnya."
                               text="Kalender menampilkan jadwal kuliah, peminjaman yang disetujui, dan jumlah pengajuan yang menunggu untuk satu ruang." />
            </div>
        @else
            @if ($selectedRoom->getStatus() === \App\Models\Room::LIVE_MAINTENANCE)
                <p role="status" class="cs-alert cs-alert-warning">
                    <span aria-hidden="true" class="cs-alert-icon">!</span>
                    <span>{{ $roomLabel }} sedang perawatan dan tidak dapat dipinjam.</span>
                </p>
            @endif
            <p class="cs-month-summary">
                <span class="cs-month-count" data-kind="approved">{{ $calendar['totals']['approved'] }} {{ mb_strtolower($countLabels['approved']) }}</span>
                <span aria-hidden="true">·</span>
                <span class="cs-month-count" data-kind="pending">{{ $calendar['totals']['pending'] }} {{ mb_strtolower($countLabels['pending']) }}</span>
                <span class="text-ink-soft">di {{ $roomLabel }} · {{ DateFormat::monthYearLong($month) }}</span>
            </p>

            {{-- Grid bulan: 7 kolom (desktop). Setiap sel = tautan ke detail tanggal (#hari-YYYY-MM-DD). --}}
            <div class="cs-month">
                <div class="cs-month-weekdays" aria-hidden="true">
                    @foreach ($calendar['weeks'][0] as $cell)
                        <span>{{ $cell['date']->locale('id')->isoFormat('ddd') }}</span>
                    @endforeach
                </div>

                <ol class="cs-month-grid" aria-labelledby="month-heading">
                    @foreach ($cells as $cell)
                        @php
                            $approved = $cell['counts']['approved'];
                            $pending = $cell['counts']['pending'];
                            $label = DateFormat::fullDate($cell['date'])
                                . ': ' . $countLabels['approved'] . ' ' . $approved
                                . ', ' . $countLabels['pending'] . ' ' . $pending
                                . ($cell['is_today'] ? ' (hari ini)' : '');
                        @endphp
                        <li class="cs-month-cell" data-in-month="{{ $cell['in_month'] ? 'true' : 'false' }}"
                            data-empty="{{ $approved + $pending > 0 ? 'false' : 'true' }}"
                            @if ($cell['is_today']) data-today="true" @endif
                            @if ($cell['is_past']) data-past="true" @endif>
                            <a href="{{ $cellUrl($cell) }}" class="cs-month-link" aria-label="{{ $label }}"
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
                    <p class="cs-month-empty">Belum ada kegiatan di {{ $roomLabel }} pada {{ DateFormat::monthYearLong($month) }}.</p>
                @endunless
            </div>
        @endif
    </section>

    @if ($selectedRoom)
        {{-- Detail tanggal: satu panel per tanggal di bulan aktif, tampil lewat anchor (#hari-..., CSS :target),
             jadi tetap berfungsi tanpa JavaScript dan tanpa parameter query. Pending hanya jumlah. --}}
        <section aria-labelledby="day-detail-heading" class="cs-day-details mb-10">
            <h2 id="day-detail-heading" class="sr-only">Detail tanggal di {{ $roomLabel }}</h2>
            <p class="cs-day-details-hint">Pilih tanggal pada kalender untuk melihat detail kegiatan di {{ $roomLabel }}.</p>

            @foreach ($cells->where('in_month', true) as $cell)
                @php
                    $key = $cell['date']->toDateString();
                    $events = $dayEvents[$key] ?? collect();
                @endphp
                <article id="hari-{{ $key }}" class="cs-day-detail cs-card cs-card-body" tabindex="-1" aria-labelledby="hari-{{ $key }}-title">
                    <div class="mb-4 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 id="hari-{{ $key }}-title" class="cs-section-title">{{ DateFormat::fullDate($cell['date']) }}</h3>
                            <p class="text-sm text-ink-soft">
                                {{ $roomLabel }} · {{ $events->count() }} kegiatan disetujui
                                · {{ $cell['counts']['pending'] }} pengajuan menunggu persetujuan · {{ now()->format('T') }}
                            </p>
                        </div>
                        @if ($canBook && ! $cell['is_past'] && $selectedRoom->getStatus() !== \App\Models\Room::LIVE_MAINTENANCE)
                            <a href="{{ route('bookings.create', ['date' => $key, 'room_id' => $selectedRoom->id]) }}" class="cs-btn cs-btn-primary">
                                Ajukan peminjaman di tanggal ini
                            </a>
                        @endif
                    </div>

                    @if ($events->isEmpty())
                        <p class="cs-calendar-empty text-left">Belum ada jadwal kuliah atau peminjaman yang disetujui.</p>
                    @else
                        <ul class="grid gap-2 sm:grid-cols-2" aria-label="Kegiatan {{ DateFormat::fullDate($cell['date']) }}">
                            @foreach ($events as $event)
                                <li class="cs-calendar-event" data-type="{{ $event['type'] }}">
                                    <p class="text-xs font-bold tabular-nums">{{ DateFormat::time($event['start']) }}–{{ DateFormat::time($event['end']) }}</p>
                                    <p class="mt-0.5 text-sm font-semibold leading-snug">{{ $event['title'] }}</p>
                                    <p class="text-xs">{{ $eventTypes[$event['type']] }}</p>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <a href="#month-heading" class="cs-link mt-4 inline-block text-sm">Kembali ke kalender</a>
                </article>
            @endforeach

            <p class="cs-alert cs-alert-info mt-6 mb-0">
                Kalender hanya merinci jadwal kuliah dan peminjaman yang disetujui; pengajuan yang menunggu persetujuan
                hanya dihitung jumlahnya. Pengajuan baru tetap melalui pemeriksaan pengelola.
            </p>
        </section>
    @endif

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
