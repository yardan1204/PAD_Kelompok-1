<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class ModuleAccess
{
    public const MODULES = [
        'schedules' => 'Kalender ruangan',
        'scan' => 'Pemindaian QR',
        'bookings' => 'Peminjaman ruangan',
        'buildings' => 'Manajemen Gedung',
        'rooms.manage' => 'Manajemen Ruangan',
        'admin.faculties' => 'Manajemen Fakultas',
        'admin.users' => 'Pengelolaan pengguna',
        'dashboard.utilization' => 'Laporan utilisasi',
    ];

    public static function configurable(string $role): array
    {
        if ($role === User::ROLE_SUPERADMIN) {
            return self::MODULES;
        }
        $modules = self::MODULES;
        if ($role !== User::ROLE_ADMIN) {
            unset($modules['admin.users'], $modules['admin.faculties']);
        }
        if (! in_array($role, [User::ROLE_ADMIN, User::ROLE_LAB_HEAD], true)) {
            unset($modules['rooms.manage'], $modules['buildings']);
        }
        if ($role === User::ROLE_BORROWER) {
            unset($modules['dashboard.utilization']);
        }

        return $modules;
    }

    public static function disabled(string $role): array
    {
        $settings = DB::table('role_module_settings')->where('role', $role)->value('disabled_modules');

        return $settings ? json_decode($settings, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public static function allows(string $route): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->isSuperadmin()) {
            return true;
        }
        $module = match (true) {
            $route === 'dashboard.utilization' => $route,
            str_starts_with($route, 'admin.users.') => 'admin.users',
            str_starts_with($route, 'admin.faculties.') => 'admin.faculties',
            str_starts_with($route, 'rooms.') && ! in_array($route, ['rooms.show', 'rooms.index'], true) => 'rooms.manage',
            default => explode('.', $route)[0],
        };
        if (! isset(self::MODULES[$module])) {
            return true;
        }

        $key = 'disabled-modules.' . $user->activeRole();
        $attributes = request()->attributes;
        if (! $attributes->has($key)) {
            $attributes->set($key, self::disabled($user->activeRole()));
        }

        return ! in_array($module, $attributes->get($key), true);
    }
}
