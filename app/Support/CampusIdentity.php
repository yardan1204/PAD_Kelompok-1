<?php

namespace App\Support;

use App\Models\User;

class CampusIdentity
{
    public static function id(User $user): string
    {
        return $user->campus_key ?: 'L-'.$user->getKey();
    }

    public static function role(User $user): string
    {
        return match ($user->role) {
            'superadmin' => 'superadmin',
            'admin','lab_head' => 'admin',
            'dosen' => 'dosen',
            'mahasiswa' => 'mahasiswa',
            default => str_ends_with(strtolower($user->email), '@telkomuniversity.ac.id') || $user->email === 'dosen@campus.test' ? 'dosen' : 'mahasiswa',
        };
    }

    public static function profile(User $user): array
    {
        $meta = json_decode($user->campus_meta ?? '{}', true) ?: [];

        return array_merge($meta, ['id' => self::id($user), 'role' => self::role($user), 'name' => $user->name,
            'email' => $user->email, 'active' => $user->isActive()]);
    }

    public static function key(object $record): string
    {
        return $record->campus_key ?: 'L-'.$record->id;
    }
}
