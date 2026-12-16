@extends('layouts.app')
@use('App\Services\ModuleAccess')
@section('title', 'Peran dan hak akses')
@section('page_header')
    <x-page-header title="Peran dan hak akses" crumb="RBAC" />
@endsection
@section('content')
    @php
        $pages = [
            'schedules' => ['calendar', 'schedules.index'],
            'scan' => ['qr', 'scan.index'],
            'bookings' => ['clipboard', $role === 'borrower' ? 'bookings.mine' : 'bookings.index'],
            'buildings' => ['building', 'buildings.index'],
            'rooms.manage' => ['monitor', 'rooms.manage'],
            'admin.faculties' => ['academic', 'admin.faculties.index'],
            'admin.users' => ['users', 'admin.users.index'],
            'dashboard.utilization' => ['chart', 'dashboard.utilization'],
        ];
        $enabled = !in_array($module, $disabled, true);
    @endphp
    <div class="access-workspace">
        <aside class="cs-card access-directory">
            <h2 class="access-heading"><x-icon name="monitor" /> Modul &amp; Halaman</h2>
            <form method="get" action="{{ route('admin.rbac.index') }}" class="access-role">
                <input type="hidden" name="module" value="{{ $module }}">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <label class="cs-form-label">Peran yang diatur
                    <select class="cs-form-control" name="role" onchange="this.form.requestSubmit()">
                        @foreach ($roles as $key => $label)
                            <option value="{{ $key }}" @selected($key === $role)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button class="cs-btn cs-btn-secondary">Tampilkan</button></noscript>
            </form>
            <nav aria-label="Modul dan halaman">
                @foreach ($modules as $key => $label)
                    <a class="access-module" @if ($key === $module) aria-current="page" @endif
                       href="{{ route('admin.rbac.index', ['role' => $role, 'module' => $key, 'tab' => $tab]) }}">
                        <x-icon :name="$pages[$key][0]" />
                        <span>{{ $label }}</span>
                        <small class="access-status" data-on="{{ in_array($key, $disabled, true) ? '0' : '1' }}">{{ in_array($key, $disabled, true) ? 'Nonaktif' : 'Aktif' }}</small>
                    </a>
                @endforeach
            </nav>
        </aside>
        <section class="cs-card access-editor">
            <nav class="access-tabs" aria-label="Tampilan modul">
                @foreach (['preview' => 'Pratinjau', 'permissions' => 'Hak akses'] as $key => $label)
                    <a @if ($tab === $key) aria-current="page" @endif href="{{ route('admin.rbac.index', ['role' => $role, 'module' => $module, 'tab' => $key]) }}">{{ $label }}</a>
                @endforeach
            </nav>
            <div class="access-body space-y-4">
                <div>
                    <p class="cs-caption">{{ $roles[$role] }}</p>
                    <h2 class="cs-section-title">{{ $modules[$module] }}</h2>
                </div>
                @if ($tab === 'preview')
                    @if ($enabled && ModuleAccess::allows($pages[$module][1]))
                        <p class="cs-caption">Pratinjau halaman dari akun admin saat ini.</p>
                        <iframe class="access-preview" sandbox="" tabindex="-1" loading="lazy"
                                title="Pratinjau {{ $modules[$module] }}" src="{{ route($pages[$module][1]) }}"></iframe>
                    @else
                        <p class="access-empty">{{ $enabled ? 'Akun admin saat ini tidak memiliki akses ke pratinjau halaman.' : 'Akses modul ini dinonaktifkan untuk peran yang dipilih.' }}</p>
                    @endif
                @elseif ($role === \App\Models\User::ROLE_SUPERADMIN)
                    <p>Superadmin memiliki akses ke seluruh modul.</p>
                @else
                    <form method="post" action="{{ route('admin.rbac.modules', $role) }}" class="space-y-4">
                        @csrf @method('PUT')
                        <input type="hidden" name="module" value="{{ $module }}">
                        <label class="access-permission">
                            <span><strong>Akses halaman</strong><small>Izinkan peran ini membuka {{ $modules[$module] }}.</small></span>
                            <input type="checkbox" name="enabled" value="1" @checked($enabled)>
                        </label>
                        <button class="cs-btn cs-btn-primary">Simpan hak akses</button>
                    </form>
                @endif
            </div>
        </section>
    </div>
    @unless (config('access.superadmin_only'))
    <section class="cs-card cs-card-body space-y-4">
        <h2 class="cs-section-title">Penugasan peran pengguna</h2>
        @foreach ($accounts as $account)
            <form method="POST" action="{{ route('admin.rbac.assign', $account) }}" class="border-t border-border py-3 space-y-2">
                @csrf @method('PUT')
                <p><strong>{{ $account->name }}</strong> · {{ $account->email }}</p>
                <p class="cs-caption">Peran utama · {{ $roles[$account->role] ?? $account->roleLabel() }}</p>
                <fieldset class="flex flex-wrap gap-4">
                    <legend class="cs-form-label">Peran tambahan</legend>
                    @foreach ($roles as $key => $label)
                        @if ($key !== $account->role)
                            <label><input type="checkbox" name="roles[]" value="{{ $key }}" @checked(in_array($key, $account->extra_roles ?? [], true))> {{ $label }}</label>
                        @endif
                    @endforeach
                </fieldset>
                <button class="cs-btn cs-btn-secondary cs-btn-sm">Simpan peran</button>
            </form>
        @endforeach
        {{ $accounts->links() }}
    </section>
    @endunless
@endsection
