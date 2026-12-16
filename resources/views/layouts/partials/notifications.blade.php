<details class="cs-profile-menu cs-notices" name="navbar-menu">
    <summary class="cs-nav-control" aria-label="{{ __('Notifikasi') }}" title="{{ __('Notifikasi') }}">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10 21a2 2 0 0 0 4 0"/>
        </svg>
    </summary>
    <div class="cs-profile-panel">
        <strong>{{ __('Notifikasi') }}</strong>
        @forelse ($updates as $booking)
            <a class="cs-notice-item" href="{{ $isLeader ? route('dashboard.admin').'#approval' : route('bookings.show', $booking) }}">
                <strong>{{ $booking->room?->name }}</strong>
                <span>{{ __(\App\Models\Booking::STATUS_LABELS[$booking->status]) }}</span>
            </a>
        @empty
            <p>{{ __('Belum ada notifikasi.') }}</p>
        @endforelse
    </div>
</details>
