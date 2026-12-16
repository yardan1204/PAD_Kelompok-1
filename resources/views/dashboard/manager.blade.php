@extends('layouts.app')

@use('App\Support\DateFormat')
@use('App\Models\Booking')

@php($isLeader = auth()->user()->hasRole(\App\Models\User::ROLE_LEADER))

@section('title', $dashboardTitle ?? 'Dashboard')

@section('page_header')
    <x-page-header class="cs-dashboard-header" :title="$dashboardTitle ?? 'Dashboard'" />
@endsection

@section('content')
    <dl class="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="{{ __('Pengajuan Disetujui') }}" :value="$stats['approved']" icon="check-circle" tone="approved" />
        <x-stat-card label="{{ __('Pengajuan Diproses') }}" :value="$stats['pending']" icon="clock" tone="pending" />
        <x-stat-card label="{{ __('Pengajuan Ditolak') }}" :value="$stats['rejected']" icon="close" tone="rejected" />
        <x-stat-card label="{{ __('Perlu Tindakan') }}" :value="$stats['pending']" icon="alert" tone="pending" />
    </dl>

    <section id="approval" class="cs-card mb-6" aria-labelledby="approval-heading">
        <div class="cs-dashboard-section-head">
            <h2 id="approval-heading" class="cs-section-title">{{ __('Riwayat Pengajuan') }}</h2>
            @unless ($isLeader)
                <a class="cs-link" href="{{ route('bookings.index') }}">{{ __('Semua peminjaman') }}</a>
            @endunless
        </div>
        <div class="relative overflow-x-auto">
            <table class="cs-table">
                <thead><tr>
                    <th scope="col">{{ __('Pemohon') }}</th><th scope="col">{{ __('Ruangan') }}</th>
                    <th scope="col">{{ __('Keperluan') }}</th><th scope="col">{{ __('Jadwal') }}</th>
                    <th scope="col">{{ __('Status') }}</th><th scope="col">{{ __('Tindakan') }}</th>
                </tr></thead>
                <tbody>
                    @forelse ($bookingHistory as $booking)
                        <tr>
                            <th scope="row"><a class="cs-link" href="{{ route('bookings.show', $booking) }}">{{ $booking->requester_name ?? $booking->user?->name }}</a></th>
                            <td>{{ $booking->room?->name }}</td><td>{{ $booking->purpose }}</td>
                            <td>{{ DateFormat::range($booking->start_time, $booking->end_time) }}</td>
                            <td><x-status-badge :status="$booking->status" domain="booking" /></td>
                            <td>
                                @if ($booking->status === Booking::STATUS_PENDING)
                                    @include('bookings.partials.actions.pending', ['approvalOnly' => true])
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6">{{ __('Belum ada pengajuan.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($bookingHistory->hasPages())
            <div class="p-4">{{ $bookingHistory->links() }}</div>
        @endif
    </section>

    <section class="cs-card" aria-labelledby="occupancy-heading">
        <div class="cs-dashboard-section-head">
            <div>
                <h2 id="occupancy-heading" class="cs-section-title">{{ __('Okupansi Ruangan') }}</h2>
                <p class="cs-caption">{{ $day->locale(app()->getLocale())->translatedFormat('l, d F Y') }} · {{ \Illuminate\Support\Number::format($occupancy, precision: 2, locale: app()->getLocale()) }}% {{ __('slot ruang terjadwal') }}</p>
            </div>
            <form method="get" class="flex items-end gap-2">
                <label class="cs-form-label">{{ __('Tanggal') }}
                    <input type="date" name="date" class="cs-form-control" value="{{ $day->toDateString() }}" required>
                </label>
                <button class="cs-btn cs-btn-secondary">{{ __('Tampilkan') }}</button>
            </form>
        </div>
        @forelse ($buildings as $building => $buildingRooms)
            <details class="cs-occupancy-group" @if ($building === $initialBuilding) open @endif>
                <summary>{{ $building }} <small>{{ $buildingRooms->count() }} {{ __('ruangan') }}</small> <x-icon name="chevron-down" /></summary>
                <div class="cs-occupancy-scroll" tabindex="0" role="region" aria-label="Okupansi {{ $building }}">
                    <table class="cs-occupancy">
                        <caption class="sr-only">Jadwal dan peminjaman per slot 30 menit di {{ $building }}</caption>
                        <thead><tr>
                            <th scope="col">{{ __('Waktu') }}</th>
                            @foreach ($buildingRooms as $room)
                                <th scope="col"><a href="{{ route('rooms.show', $room) }}">{{ $room->name }}</a><small>{{ $room->code }}</small></th>
                            @endforeach
                        </tr></thead>
                        <tbody>
                            @foreach ($slots as $time => $activities)
                                <tr>
                                    <th scope="row">{{ $time }}</th>
                                    @foreach ($buildingRooms as $room)
                                        <td @class(['scheduled' => $activities->has($room->id)])>
                                            @foreach ($activities->get($room->id, []) as $event)
                                                <span>{{ $event['title'] }}</span>
                                            @endforeach
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </details>
        @empty
            <p class="p-5">{{ __('Belum ada ruangan terdaftar.') }}</p>
        @endforelse
    </section>
@endsection
