{{-- Isi satu sel grid jam (week-grid). Variabel: $cell, $day (date, key, closed), $end (jam selesai sel), $status
     (teks status), $bookUrl(key, time), $canBook, $withTime (daftar ponsel: tampilkan jam). Status selalu berupa teks. --}}
@use('App\Services\CalendarService')

@php
    $range = str_replace(':', '.', $cell['time']) . '–' . str_replace(':', '.', $end);
    $withTime = $withTime ?? false;
    $bookable = $canBook && ! $cell['past']
        && in_array($cell['state'], [CalendarService::SLOT_AVAILABLE, CalendarService::SLOT_PENDING], true);
@endphp

@if ($withTime && $cell['state'] !== CalendarService::SLOT_CLOSED)
    <span class="cs-slot-time">{{ $range }}</span>
@endif

@switch($cell['state'])
    @case(CalendarService::SLOT_CLOSED)
        <span class="cs-slot-title">LIBUR</span>
        <span class="sr-only">{{ \App\Support\DateFormat::dayName($day['date']) }} libur, tidak bisa dipilih.</span>
        @break

    @case(CalendarService::SLOT_SCHEDULE)
    @case(CalendarService::SLOT_BOOKING)
        <span class="cs-slot-title">{{ $cell['title'] }}</span>
        <span class="cs-slot-meta">{{ $status }}@unless ($withTime)<span class="sr-only">, {{ $range }}</span>@endunless</span>
        @break

    @case(CalendarService::SLOT_PENDING)
        @if ($bookable)
            <a href="{{ $bookUrl($day['key'], $cell['time']) }}" class="cs-slot-link">
                <span class="cs-slot-title">Diajukan</span>
                <span class="cs-slot-meta">Ajukan juga<span class="sr-only"> {{ $range }}; slot ini sudah diajukan dan menunggu persetujuan, pengajuan baru bisa bentrok</span></span>
            </a>
        @else
            <span class="cs-slot-title">Diajukan</span>
            <span class="cs-slot-meta">{{ $status }}@unless ($withTime)<span class="sr-only">, {{ $range }}</span>@endunless</span>
        @endif
        @break

    @default
        @if ($bookable)
            <a href="{{ $bookUrl($day['key'], $cell['time']) }}" class="cs-slot-link">
                <span @class(['cs-slot-meta', 'sr-only' => ! $withTime])>Tersedia · ajukan<span class="sr-only"> {{ $range }}</span></span>
            </a>
        @else
            <span @class(['cs-slot-meta', 'sr-only' => ! $withTime])>{{ $status }}@unless ($withTime) {{ $range }}@endunless</span>
        @endif
@endswitch
