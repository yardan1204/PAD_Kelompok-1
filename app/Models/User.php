<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_BORROWER = 'borrower';
    public const ROLE_LAB_HEAD = 'lab_head';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_SUPERADMIN = 'superadmin';
    public const ROLE_LEADER = 'leader';

    protected $attributes = ['role' => self::ROLE_BORROWER];

    // Satu-satunya tempat label role berbahasa Indonesia (dipakai view & requester_role booking).
    public const ROLE_LABELS = [
        self::ROLE_BORROWER => 'Mahasiswa / Dosen',
        self::ROLE_LAB_HEAD => 'Pengelola Ruang / Kepala Lab',
        self::ROLE_ADMIN => 'Admin Akademik',
        self::ROLE_LEADER => 'Pimpinan',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'extra_roles' => 'array',
        ];
    }

    // Akun dinonaktifkan admin tidak bisa login (default kolom: aktif).
    public function isActive(): bool
    {
        return (bool) ($this->getAttribute('is_active') ?? true);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    public static function selectableRoles(): array
    {
        return config('access.superadmin_only')
            ? [self::ROLE_SUPERADMIN => 'Superadmin']
            : self::ROLE_LABELS + [self::ROLE_SUPERADMIN => 'Superadmin'];
    }

    public function isSuperadmin(): bool
    {
        return $this->role === self::ROLE_SUPERADMIN
            || (config('access.superadmin_only') && $this->role === self::ROLE_ADMIN);
    }

    public function assignedRoles(): array
    {
        if ($this->isSuperadmin()) {
            return [self::ROLE_SUPERADMIN];
        }
        if (config('access.superadmin_only')) {
            return [];
        }

        return array_values(array_unique([$this->role, ...($this->extra_roles ?? [])]));
    }

    public function activeRole(): string
    {
        if ($this->isSuperadmin()) {
            return self::ROLE_SUPERADMIN;
        }

        $selected = session('active_role.' . $this->getKey());

        return is_string($selected) && in_array($selected, $this->assignedRoles(), true)
            ? $selected
            : (string) $this->role;
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->activeRole(), $roles, true)
            || ($this->isSuperadmin() && in_array(self::ROLE_ADMIN, $roles, true));
    }

    // Inisial avatar: huruf pertama dua kata pertama nama (mis. "Andi Pratama" -> "AP").
    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim((string) $this->name)) ?: [])
            ->filter()
            ->take(2)
            ->map(fn (string $word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('') ?: '?';
    }

    public function roleLabel(): string
    {
        $role = $this->activeRole();

        return self::selectableRoles()[$role] ?? self::ROLE_LABELS[$role] ?? $role;
    }

    public function canApproveBookings(): bool
    {
        return $this->hasRole(self::ROLE_LAB_HEAD, self::ROLE_ADMIN);
    }
}
