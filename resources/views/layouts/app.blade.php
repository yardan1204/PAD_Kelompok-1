<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Dashboard') · Campus Space</title>

    {{-- Slot tambahan untuk <head>, misalnya auto-refresh di dashboard --}}
    @stack('head')

    @include('layouts.partials.assets')
</head>
@php
    $user = auth()->user();
    $isBorrower = $user?->hasRole(\App\Models\User::ROLE_BORROWER);
    $isManager = $user?->hasRole(\App\Models\User::ROLE_LAB_HEAD, \App\Models\User::ROLE_ADMIN);
    $isLeader = $user?->hasRole(\App\Models\User::ROLE_LEADER);
    $isAdmin = $user?->hasRole(\App\Models\User::ROLE_ADMIN);
@endphp
<body>
    <a href="#main-content" class="cs-skip-link">{{ __('Lewati ke konten utama') }}</a>

    <div class="cs-shell">
        {{-- ===================== SIDEBAR ===================== --}}
        <aside id="cs-sidebar" class="cs-sidebar" data-drawer aria-label="{{ __('Menu aplikasi') }}">
            <div class="flex items-start justify-between gap-2">
                <a href="{{ route('dashboard') }}" class="cs-sidebar-brand" aria-label="Campus Space">
                    <span class="cs-logo" aria-hidden="true">C</span>
                    <span>
                        <span class="cs-sidebar-brand-name">Campus Space</span>
                        <span class="cs-sidebar-brand-tagline">{{ __('Laboratorium FRI') }}</span>
                    </span>
                </a>
                <button type="button" class="cs-icon-btn cs-desktop-menu" aria-controls="cs-sidebar"
                        aria-expanded="true" aria-label="{{ __('Perkecil sidebar') }}" title="{{ __('Perkecil sidebar') }}" data-sidebar-toggle>
                    <x-icon name="panel-left" class="sidebar-rest" />
                    <x-icon name="panel-left-close" class="sidebar-collapse" />
                    <x-icon name="panel-left-open" class="sidebar-expand" />
                </button>
                <button type="button" class="cs-icon-btn cs-drawer-toggle"
                        data-drawer-close aria-label="{{ __('Tutup menu') }}">
                    <x-icon name="close" />
                </button>
            </div>

            <nav aria-label="{{ __('Navigasi utama') }}">
                <div class="cs-sidebar-group">
                    <p class="cs-sidebar-heading">{{ __('Menu utama') }}</p>
                    <ul class="cs-sidebar-list">
                        <x-sidebar-link route="dashboard" icon="home" :active="$isAdmin ? ['dashboard', 'home'] : ['dashboard', 'dashboard.borrower', 'dashboard.admin', 'home']">Dashboard</x-sidebar-link>
                        @if ($isAdmin)
                            <x-sidebar-link route="dashboard.admin" icon="chart">{{ __('Dashboard Admin') }}</x-sidebar-link>
                        @endif

                        <x-sidebar-link route="rooms.index" icon="search" :active="['rooms.index', 'rooms.show']">{{ __('Jelajahi Ruangan') }}</x-sidebar-link>
                        <x-sidebar-link route="schedules.index" icon="calendar" active="schedules.*">{{ __('Jadwal Ruangan') }}</x-sidebar-link>


                        @if ($isBorrower)
                            <x-sidebar-link route="bookings.mine" icon="clipboard" :active="['bookings.mine', 'bookings.create', 'bookings.show', 'bookings.edit']">{{ __('Peminjaman Saya') }}</x-sidebar-link>
                            <x-sidebar-link route="scan.index" icon="qr" active="scan.*">{{ __('Pindai QR') }}</x-sidebar-link>
                        @elseif ($isManager)
                            @if ($user->isSuperadmin())
                                <x-sidebar-link route="scan.index" icon="qr" active="scan.*">{{ __('Pindai QR') }}</x-sidebar-link>
                                <x-sidebar-link route="bookings.mine" icon="clipboard" active="bookings.mine">{{ __('Peminjaman Saya') }}</x-sidebar-link>
                            @endif
                            <x-sidebar-link route="bookings.index" icon="clipboard" :active="['bookings.index', 'bookings.create', 'bookings.show', 'bookings.edit']">{{ __('Peminjaman') }}</x-sidebar-link>
                        @endif

                        @if ($isManager || $isLeader)
                            <x-sidebar-link route="dashboard.utilization" icon="chart" active="dashboard.utilization">{{ __('Laporan Utilisasi') }}</x-sidebar-link>
                        @endif
                    </ul>
                </div>

                @if ($isManager)
                    <div class="cs-sidebar-group">
                        <p class="cs-sidebar-heading">{{ __('Pengelolaan') }}</p>
                        <ul class="cs-sidebar-list">
                            <x-sidebar-link route="buildings.index" icon="building" active="buildings.*">{{ __('Manajemen Gedung') }}</x-sidebar-link>
                            <x-sidebar-link route="rooms.manage" icon="monitor" :active="['rooms.manage', 'rooms.create', 'rooms.edit']">{{ __('Manajemen Ruangan') }}</x-sidebar-link>
                            <x-sidebar-link route="rooms.qr.index" icon="printer" active="rooms.qr.*">{{ __('Cetak QR Ruangan') }}</x-sidebar-link>
                            @if ($isAdmin)
                                <x-sidebar-link route="admin.faculties.index" icon="academic" active="admin.faculties.*">{{ __('Manajemen Fakultas') }}</x-sidebar-link>
                                <x-sidebar-link route="admin.rbac.index" icon="users" active="admin.rbac.*">{{ __('Peran dan hak akses') }}</x-sidebar-link>
                                <x-sidebar-link route="admin.users.index" icon="users" active="admin.users.*">{{ __('Pengguna') }}</x-sidebar-link>
                            @endif
                        </ul>
                    </div>
                @endif
            </nav>

        </aside>
        <div class="cs-drawer-overlay" data-drawer-overlay hidden></div>

        {{-- ===================== KOLOM KONTEN ===================== --}}
        <div class="cs-main-col">
            <header class="cs-topbar">
                <button type="button" class="cs-icon-btn cs-drawer-toggle" data-drawer-open
                        aria-controls="cs-sidebar" aria-expanded="false" aria-label="{{ __('Buka menu') }}">
                    <x-icon name="menu" />
                </button>
                @unless ($isLeader)
                    <form class="cs-nav-search" action="{{ route('rooms.index') }}" method="GET" role="search">
                        <x-icon name="search" />
                        <input type="search" name="q" maxlength="100" placeholder="{{ __('Cari ruangan…') }}" aria-label="{{ __('Cari ruangan') }}">
                    </form>
                @endunless
                {{-- Akun belum terhubung ke unit akademik: nama fakultas memakai teks tetap. --}}
                <a class="cs-topbar-brand" href="{{ route('dashboard') }}">Campus Space</a>
                @if ($isLeader)
                    <p class="cs-topbar-faculty">{{ __('Fakultas Rekayasa Industri') }}</p>
                @endif

                <div class="cs-navbar-tools">
                    @include('layouts.partials.notifications')
                    <x-theme-toggle />
                    <details class="cs-profile-menu cs-language-menu" name="navbar-menu">
                        <summary class="cs-nav-control" aria-label="{{ __('Bahasa') }}" title="{{ __('Bahasa') }}">
                            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M3 5h12M9 3v2m3 0c-1 5-4 8-8 11m2-8c1 3 3 5 6 7m1 6 4.5-11L22 21m-7.5-3.5h6"/>
                            </svg>
                        </summary>
                        <div class="cs-profile-panel">
                            @foreach (['id' => 'Bahasa Indonesia', 'en' => 'English'] as $locale => $language)
                                <form method="POST" action="{{ route('language.update', $locale) }}">
                                    @csrf
                                    <button class="cs-language-option" lang="{{ $locale }}" @if (app()->getLocale() === $locale) aria-current="true" @endif>
                                        {{ $language }} @if (app()->getLocale() === $locale)<x-icon name="check" />@endif
                                    </button>
                                </form>
                            @endforeach
                        </div>
                    </details>
                </div>
                @auth
                    <details class="cs-profile-menu cs-account-menu" name="navbar-menu">
                        <summary aria-label="{{ __('Menu profil') }} {{ $user->name }}">
                            <span class="cs-avatar" aria-hidden="true">{{ $user->initials() }}</span>
                            <span class="hidden sm:block">
                                <span class="cs-user-name">{{ $user->name }}</span>
                                <span class="cs-user-role">{{ $user->roleLabel() === 'Superadmin' ? 'Super Admin' : __($user->roleLabel()) }}</span>
                            </span>
                            <x-icon name="chevron-down" class="profile-chevron" />
                        </summary>
                        <div class="cs-profile-panel">
                            @if ($user->isSuperadmin() || count($user->assignedRoles()) > 1)
                                <form method="POST" action="{{ route('profile.role') }}">
                                    @csrf
                                    <label class="cs-form-label">{{ __('Ganti peran') }}
                                        <select name="role" class="cs-form-control">
                                            @foreach ($user->assignedRoles() as $role)
                                                <option value="{{ $role }}" @selected($role === $user->activeRole())>{{ __($user::selectableRoles()[$role] ?? $user->roleLabel()) }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button class="cs-btn cs-btn-secondary mt-2">{{ __('Terapkan') }}</button>
                                </form>
                            @endif
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="cs-btn cs-btn-primary cs-btn-sm" data-loading-text="{{ __('Keluar...') }}">
                                <x-icon name="logout" class="h-4 w-4 sm:hidden" />
                                <span>{{ __('Keluar') }}</span>
                            </button>
                        </form>
                        </div>
                    </details>
                @endauth
            </header>

            <main id="main-content" tabindex="-1" class="cs-content focus:outline-none">
                @hasSection('page_header')
                    @yield('page_header')
                @endif

                @include('layouts.partials.flash')

                @yield('content')
            </main>

        </div>
    </div>

    {{-- Dialog konfirmasi umum untuk semua <form data-confirm> (hapus, batal, setujui, perbarui QR). --}}
    <x-confirm-dialog id="cs-confirm-dialog" title="Konfirmasi tindakan" />

    {{-- Mode CDN: interaksi (campus-space.js) disisipkan langsung; mode Vite memuatnya lewat app.js. --}}
    @unless (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        <script>{!! file_get_contents(resource_path('js/campus-space.js')) !!}</script>
    @endunless
</body>
</html>
