@use('App\Support\DateFormat')
@php
    $params = array_filter(['mode' => $mode, 'room_id' => $selectedRoom?->id]);
    $previous = $mode === 'month' ? $date->copy()->subMonthNoOverflow() : $date->copy()->subWeek();
    $next = $mode === 'month' ? $date->copy()->addMonthNoOverflow() : $date->copy()->addWeek();
    $activeDay = $days[$date->toDateString()];
@endphp
<section class="mb-10 space-y-4" aria-label="Kalender penggunaan ruangan">
    <form action="{{ route('schedules.index') }}" class="flex flex-wrap items-end gap-3">
        <input type="hidden" name="mode" value="{{ $mode }}">
        <label class="cs-form-label">Ruang / Lab
            <select class="cs-form-control" name="room_id">
                <option value="">Semua ruangan</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->id }}" @selected($selectedRoom?->is($room))>{{ $room->code }} · {{ $room->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="cs-form-label">Tanggal <input class="cs-form-control" type="date" required name="date" value="{{ $date->toDateString() }}"></label>
        <button class="cs-btn cs-btn-secondary">Tampilkan</button>
        @if ($selectedRoom)
            <a class="cs-link" href="{{ route('rooms.show', $selectedRoom) }}">Detail {{ $selectedRoom->name }}</a>
        @endif
    </form>
    <div class="room-calendar">
        <div class="room-calendar-toolbar">
            <strong>Kalender</strong>
            <div class="flex items-center gap-3">
                <a class="cs-icon-btn" aria-label="Periode sebelumnya" href="{{ route('schedules.index', $params + ['date' => $previous->toDateString()]) }}"><x-icon name="chevron-left" /></a>
                <strong>{{ $mode === 'month' ? $date->locale('id')->isoFormat('MMMM YYYY') : DateFormat::weekRange($days->first()['date'], $days->last()['date']) }}</strong>
                <a class="cs-icon-btn" aria-label="Periode berikutnya" href="{{ route('schedules.index', $params + ['date' => $next->toDateString()]) }}"><x-icon name="chevron-right" /></a>
            </div>
            <form action="{{ route('schedules.index') }}">
                <input type="hidden" name="date" value="{{ $date->toDateString() }}">
                @if ($selectedRoom)<input type="hidden" name="room_id" value="{{ $selectedRoom->id }}">@endif
                <select class="cs-form-control" name="mode" aria-label="Tampilan kalender" data-calendar-mode>
                    <option value="month" @selected($mode === 'month')>Bulan</option>
                    <option value="week" @selected($mode === 'week')>Minggu</option>
                </select>
                <noscript><button>Tampilkan</button></noscript>
            </form>
        </div>
        <div class="room-calendar-scroll" tabindex="0" aria-label="Grid kalender">
            <div class="room-month">
                @foreach (['Sen','Sel','Rab','Kam','Jum','Sab','Min'] as $label)
                    <div class="room-weekday">{{ $label }}</div>
                @endforeach
                @foreach ($days as $key => $day)
                    <div class="room-day @if ($mode === 'month' && !$day['date']->isSameMonth($date)) outside @endif">
                        <a class="room-date" @if($day['is_today']) aria-current="date" @endif
                           aria-label="{{ DateFormat::longDate($day['date']) }}" data-selected="{{ $key === $date->toDateString() ? 'true' : 'false' }}"
                           href="{{ route('schedules.index', $params + ['date' => $key]) }}#day-slots">{{ $day['date']->day }}</a>
                        @foreach ($day['events'] as $event)
                            <a class="room-event" data-type="{{ $event['type'] }}" href="{{ route('rooms.show', $event['room_id']) }}" title="{{ $event['room_name'] }} · {{ $event['title'] }}">
                                {{ $event['start']->lt($day['date']) ? '00:00' : DateFormat::time($event['start']) }} {{ $event['room_name'] }} · {{ $event['title'] }}
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>
    </div>
    <ul class="flex gap-4 text-sm" aria-label="Keterangan warna">
        @foreach ($eventTypes as $type => $label)<li class="cs-calendar-legend" data-type="{{ $type }}">{{ $label }}</li>@endforeach
    </ul>
    <section id="day-slots" aria-labelledby="slot-heading" class="cs-card cs-card-body space-y-4">
        <h2 id="slot-heading" class="cs-section-title">{{ DateFormat::longDate($date) }} · WIB</h2>
        @if (!$selectedRoom)
            <p>Pilih ruang untuk melihat jam penggunaan dan ketersediaannya.</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($rooms as $room)
                    <a class="cs-btn cs-btn-secondary" href="{{ route('schedules.index', ['room_id' => $room->id, 'mode' => $mode, 'date' => $date->toDateString()]) }}#day-slots">{{ $room->code }} · {{ $room->name }}</a>
                @endforeach
            </div>
        @else
            <a class="cs-link" href="{{ route('rooms.show', $selectedRoom) }}">{{ $selectedRoom->name }} · {{ $selectedRoom->typeLabel() }} · {{ $selectedRoom->building }} · Lantai {{ $selectedRoom->floor ?? '—' }} <x-icon name="arrow-right" /></a>
            @if ($selectedRoom->photoUrl())
                <img class="room-slot-photo" src="{{ $selectedRoom->photoUrl() }}" alt="Foto {{ $selectedRoom->name }}" loading="lazy">
            @endif
            @can('create', \App\Models\Booking::class)
                <p class="cs-caption">Pilih jam mulai atau seret melintasi slot kosong untuk mengajukan penggunaan ruangan.</p>
            @endcan
            <div class="room-slots" data-room-slots>
                @for ($minute = 0; $minute < 1440; $minute += 30)
                    @php
                        $from = $date->copy()->addMinutes($minute);
                        $until = $from->copy()->addMinutes(30);
                        $busy = $activeDay['events']->first(fn ($e) => $e['start']->lt($until) && $e['end']->gt($from));
                        $available = !$busy && $selectedRoom->getStatus() !== 'maintenance' && $from->gte(now());
                    @endphp
                    <button type="button" class="room-slot" data-start="{{ DateFormat::inputValue($from) }}" data-end="{{ DateFormat::inputValue($until) }}"
                        @disabled(!$available || !auth()->user()->can('create', \App\Models\Booking::class))>
                        <strong>{{ $from->format('H:i') }}</strong>
                        <span>{{ $busy ? $busy['title'] : ($selectedRoom->getStatus() === 'maintenance' ? 'Perawatan' : ($from->isPast() ? 'Lewat' : 'Kosong')) }}</span>
                    </button>
                @endfor
            </div>
            @can('create', \App\Models\Booking::class)
                <dialog id="slot-confirm" class="room-slot-dialog" aria-labelledby="slot-question">
                    <form action="{{ route('bookings.create') }}" class="space-y-4">
                        <h3 id="slot-question" class="cs-section-title">Ajukan penggunaan ruangan di jam ini?</h3>
                        <p>{{ $selectedRoom->name }} · {{ DateFormat::longDate($date) }} · WIB</p>
                        <input type="hidden" name="room_id" value="{{ $selectedRoom->id }}">
                        <input type="hidden" name="start_time">
                        <p>Mulai <strong data-start-label></strong></p>
                        <label class="cs-form-label">Selesai <select class="cs-form-control" required name="end_time"></select></label>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="cs-btn cs-btn-secondary" data-cancel-slot>Batal</button>
                            <button class="cs-btn cs-btn-primary">Lanjutkan pengajuan</button>
                        </div>
                    </form>
                </dialog>
            @endcan
        @endif
    </section>
</section>
