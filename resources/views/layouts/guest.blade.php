@php
    $isLogin = request()->routeIs('login');
    $loginTagline = 'LABORATORIUM TELKOM UNIVERSITY';
@endphp
<!DOCTYPE html>
<html lang="id" @if ($isLogin) class="cs-login-document" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') · Campus Space</title>

    @include('layouts.partials.assets')
</head>
<body>
    <a href="#main-content" class="cs-skip-link">Lewati ke konten utama</a>

    @hasSection('code')
        <main id="main-content" class="cs-error-page">
            <x-grid-shape />
            @yield('content')
        </main>
    @else
        <div @class(['cs-auth', 'cs-login' => $isLogin])>
            @if ($isLogin)
                <img class="cs-login-photo" src="{{ asset('images/TULT-HALF.jpg') }}"
                     width="5472" height="3078" alt="" fetchpriority="high">
            @endif
            <main id="main-content" class="cs-auth-main">
                <div class="cs-auth-form">
                    <div class="cs-mobile-brand">
                        <span class="cs-logo" aria-hidden="true">C</span>
                        <span>
                            Campus Space
                            @if ($isLogin)
                                <span class="cs-sidebar-brand-tagline">{{ $loginTagline }}</span>
                            @endif
                        </span>
                    </div>
                    @include('layouts.partials.flash', ['hideValidationSummary' => $isLogin && session('invalid_credentials')])

                    @yield('content')
                </div>
            </main>

            <section class="cs-auth-brand" aria-label="Campus Space">
                @unless ($isLogin)
                    <x-grid-shape />
                @endunless
                <div class="cs-sidebar-brand mb-0">
                    <span class="cs-logo" aria-hidden="true">C</span>
                    <span>
                        <span class="cs-sidebar-brand-name">Campus Space</span>
                        <span class="cs-sidebar-brand-tagline">{{ $isLogin ? $loginTagline : 'Laboratorium FRI' }}</span>
                    </span>
                </div>

                <div @class(['max-w-md' => ! $isLogin])>
                    @unless ($isLogin)
                        <p class="cs-eyebrow text-[color:var(--cs-color-primary-bright)]">Fakultas Rekayasa Industri</p>
                    @endunless
                    <p class="cs-auth-headline">Ruang untuk setiap kegiatan.</p>
                    @if ($isLogin)
                        <p class="mt-4 max-w-md text-base">Periksa jadwal laboratorium dan ajukan peminjaman ruangan. Kode akses ruangan nantinya tersedia di aplikasi ini.</p>
                    @else
                        <p class="mt-4 text-base">Periksa jadwal laboratorium, ajukan peminjaman, lalu catat penggunaan ruangan lewat QR di pintu.</p>
                    @endif
                </div>

                @unless ($isLogin)
                    <p class="text-xs text-[color:var(--cs-color-primary-bright)]">Campus Space · FRI · Waktu aplikasi {{ \App\Support\DateFormat::timezoneLabel() }}</p>
                @endunless
            </section>
        </div>

    @endif
    @unless (request()->routeIs('login'))
        <div class="cs-guest-theme"><x-theme-toggle /></div>
    @endunless

    @unless (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        <script>{!! file_get_contents(resource_path('js/campus-space.js')) !!}</script>
    @endunless
</body>
</html>
