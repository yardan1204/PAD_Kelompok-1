<?php

namespace App\Models;

use App\Strategies\ClassroomUtilizationStrategy;
use App\Strategies\LaboratoryUtilizationStrategy;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Room extends BaseCampusEntity
{
    private int $minimumCapacity = 1;

    // Status yang disimpan hanya available / maintenance. "occupied" & "booked"
    // diturunkan otomatis dari booking lewat getLiveStatus() (D4).
    public const STATUSES = [
        'available',
        'maintenance',
    ];

    private array $allowedStatuses = self::STATUSES;

    // Status live (dihitung, tidak disimpan) dan labelnya untuk UI.
    public const LIVE_AVAILABLE = 'available';
    public const LIVE_BOOKED = 'booked';
    public const LIVE_OCCUPIED = 'occupied';
    public const LIVE_MAINTENANCE = 'maintenance';

    public const LIVE_STATUS_LABELS = [
        self::LIVE_AVAILABLE => 'Tersedia sekarang',
        self::LIVE_OCCUPIED => 'Sedang digunakan',
        self::LIVE_BOOKED => 'Dipesan ≤2 jam',
        self::LIVE_MAINTENANCE => 'Perawatan',
    ];

    // Versi pendek untuk badge di tabel.
    public const LIVE_STATUS_SHORT_LABELS = [
        self::LIVE_AVAILABLE => 'Tersedia',
        self::LIVE_BOOKED => 'Dipesan',
        self::LIVE_OCCUPIED => 'Sedang digunakan',
        self::LIVE_MAINTENANCE => 'Perawatan',
    ];

    // Nilai DB = kunci Strategy utilisasi (UtilizationCalculatorContext memilih strategi dari sini).
    // Label UI hanya ditentukan di sini. Lihat penjelasan pemetaan di docs/fe/KONTRAK-VIEW.md.
    public const TYPE_LABELS = [
        LaboratoryUtilizationStrategy::ROOM_TYPE => 'Computer Lab',
        ClassroomUtilizationStrategy::ROOM_TYPE => 'Class Lab',
    ];

    // Pengurutan daftar ruang (rooms.index ?sort=). "popular" butuh withCount('bookings').
    public const SORT_LABELS = [
        'name' => 'Nama A–Z',
        'capacity' => 'Kapasitas terbesar',
        'popular' => 'Paling sering dipinjam',
    ];

    // Token QR tidak pernah diisi dari form dan tidak ikut diserialisasi.
    protected $hidden = [
        'qr_token',
    ];

    protected $fillable = [
        'academic_unit_id',
        'code',
        'type',
        'name',
        'building',
        'floor',
        'capacity',
        'status',
        'description',
        'photo_path',
    ];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
        ];
    }

    // Setiap ruang baru langsung punya token QR (isi QR = route('scan.room', qr_token)).
    protected static function booted(): void
    {
        static::creating(function (Room $room) {
            $room->qr_token ??= self::newQrToken();
        });
    }

    public static function newQrToken(): string
    {
        return Str::random(40);
    }

    /**
     * Jumlah komputer = jumlah fasilitas yang namanya mengandung "PC" / "Komputer" / "Computer".
     * Memakai relasi facilities yang sudah di-eager-load (tanpa query tambahan bila sudah dimuat).
     * 0 berarti ruang nonkomputer.
     */
    public function computerCount(): int
    {
        return (int) $this->facilities
            ->filter(fn (Facility $f) => preg_match('/\b(pc|komputer|computer)\b/i', (string) $f->name) === 1)
            ->sum(fn (Facility $f) => $f->getQuantity());
    }

    public function typeLabel(): string
    {
        return self::TYPE_LABELS[(string) $this->type] ?? (string) $this->type;
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : null;
    }

    /**
     * Filter daftar ruang dari query string (E4):
     * q (lihat scopeSearch), type, min_capacity, facility (nama fasilitas), unit (academic_unit_id).
     *
     * @param array{q?:?string,type?:?string,min_capacity?:?int,facility?:?string,unit?:?int} $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, fn (Builder $q, string $term) => $q->search($term))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $q->where('type', $type))
            ->when($filters['min_capacity'] ?? null, fn (Builder $q, $min) => $q->where('capacity', '>=', (int) $min))
            ->when($filters['unit'] ?? null, fn (Builder $q, $unit) => $q->where('academic_unit_id', (int) $unit))
            ->when($filters['facility'] ?? null, fn (Builder $q, string $name) => $q->whereHas(
                'facilities',
                fn (Builder $f) => $f->where('name', $name)
            ));
    }

    /**
     * Kata kunci pencarian ruang (satu sumber untuk rooms.index, rooms.suggest, rooms.facets, dan combobox booking):
     * kode, nama, gedung, jenis (kunci atau label), unit akademik (kode/nama), dan nama fasilitas.
     * Pencocokan toleran: tidak peka huruf besar/kecil, spasi/tanda hubung/titik diabaikan ("lab101" cocok
     * "FTE-LAB-101"), dan singkatan huruf awal kata nama ruang ("iot" cocok "Lab Internet of Things").
     * Karakter % dan _ dicari apa adanya (di-escape).
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $needle = self::normalizeTerm($term);

        if ($needle === '') {
            return $query;
        }

        $pattern = self::likePattern($needle);
        $types = collect(self::TYPE_LABELS)
            ->filter(fn (string $label, string $type) => str_contains(self::normalizeTerm($label . $type), $needle))
            ->keys()
            ->all();
        $acronyms = self::acronymMatches($needle);

        return $query->where(function (Builder $w) use ($pattern, $types, $acronyms) {
            self::whereLike($w, 'code', $pattern, 'and');
            self::whereLike($w, 'name', $pattern);
            self::whereLike($w, 'building', $pattern);
            $w->when($types, fn (Builder $q) => $q->orWhereIn($q->qualifyColumn('type'), $types))
                ->when($acronyms, fn (Builder $q) => $q->orWhereIn($q->qualifyColumn('id'), $acronyms))
                ->orWhereHas('academicUnit', function (Builder $u) use ($pattern) {
                    self::whereLike($u, 'name', $pattern, 'and');
                    self::whereLike($u, 'code', $pattern);
                })
                ->orWhereHas('facilities', fn (Builder $f) => self::whereLike($f, 'name', $pattern, 'and'));
        });
    }

    /** Urutan relevansi kata kunci: awalan kode/nama yang cocok lebih dulu, lalu yang mengandung kata kunci. */
    public function scopeOrderByRelevance(Builder $query, ?string $term): Builder
    {
        $needle = self::normalizeTerm($term);

        if ($needle !== '') {
            $prefix = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $needle) . '%';
            $code = self::normalizedColumn($query, 'code');
            $name = self::normalizedColumn($query, 'name');
            $query->orderByRaw("case when {$code} like ? escape '!' or {$name} like ? escape '!' then 0 else 1 end", [$prefix, $prefix]);
        }

        return $query->orderBy($query->qualifyColumn('name'));
    }

    // rooms.index ?sort= ("popular" butuh withCount('bookings')); label di SORT_LABELS.
    public function scopeSortBy(Builder $query, ?string $sort): Builder
    {
        return match ($sort) {
            'capacity' => $query->orderByDesc('capacity')->orderBy('name'),
            'popular' => $query->orderByDesc('bookings_count')->orderBy('name'),
            default => $query->orderBy('name'),
        };
    }

    /** Kata kunci ternormalisasi: huruf kecil, tanpa spasi, tanda hubung, dan titik. */
    public static function normalizeTerm(?string $term): string
    {
        return (string) preg_replace('/[\s.\-]+/u', '', mb_strtolower(trim((string) $term)));
    }

    /** Pola LIKE "mengandung" untuk kata kunci ternormalisasi; % _ ! di-escape (ESCAPE '!' di MySQL & SQLite). */
    public static function likePattern(string $term): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
    }

    /** where/orWhere "kolom ternormalisasi LIKE pola ESCAPE '!'" (pola dari likePattern(normalizeTerm())). */
    public static function whereLike(Builder $query, string $column, string $pattern, string $boolean = 'or'): Builder
    {
        return $query->whereRaw(self::normalizedColumn($query, $column) . " like ? escape '!'", [$pattern], $boolean);
    }

    /** SQL kolom yang dinormalisasi sama seperti normalizeTerm(): lower + buang spasi, '-', '.'. */
    private static function normalizedColumn(Builder $query, string $column): string
    {
        $wrapped = $query->getQuery()->getGrammar()->wrap($query->getModel()->qualifyColumn($column));

        return "replace(replace(replace(lower({$wrapped}), ' ', ''), '-', ''), '.', '')";
    }

    /**
     * Id ruang yang singkatan huruf awal kata namanya memuat kata kunci ("iot" -> "Lab Internet of Things").
     * Hanya untuk kata kunci 2-6 huruf; membaca kolom id & name saja (bukan model), di-cache per kata kunci.
     *
     * @return list<int>
     */
    private static function acronymMatches(string $needle): array
    {
        static $cache = [];

        if (! preg_match('/^\p{L}{2,6}$/u', $needle)) {
            return [];
        }

        return $cache[$needle] ??= static::query()->toBase()->pluck('name', 'id')
            ->filter(function ($name) use ($needle) {
                $initials = collect(preg_split('/[\s\-.]+/u', mb_strtolower((string) $name), -1, PREG_SPLIT_NO_EMPTY))
                    ->map(fn (string $word) => mb_substr($word, 0, 1))
                    ->implode('');

                return mb_strlen($initials) > 1 && str_contains($initials, $needle);
            })
            ->keys()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    // Aksi "Perbarui QR": QR lama yang sudah tercetak tidak berlaku lagi.
    public function regenerateQrToken(): void
    {
        $this->qr_token = self::newQrToken();
        $this->save();
    }

    // Relasi ke unit akademik
    public function academicUnit(): BelongsTo
    {
        return $this->belongsTo(AcademicUnit::class);
    }

    // Relasi ke fasilitas
    public function facilities(): HasMany
    {
        return $this->hasMany(Facility::class);
    }

    // Relasi ke jadwal
    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    // Relasi ke peminjaman
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // Getter kapasitas
    public function getCapacity(): int
    {
        return (int) $this->getAttribute('capacity');
    }

    // Setter kapasitas
    public function setCapacity(int $capacity): void
    {
        $this->setAttribute('capacity', $capacity);
    }

    // Getter status
    public function getStatus(): string
    {
        return (string) $this->getAttribute('status');
    }

    // Setter status
    public function setStatus(string $status): void
    {
        $this->setAttribute('status', $status);
    }

    // Status pemakaian ruangan saat ini untuk dashboard live (D4):
    // occupied = ada peminjam yang sudah check-in (QR) dan jadwalnya belum selesai;
    // booked   = ada booking approved yang sedang berjalan / mulai dalam 2 jam, tapi belum check-in.
    public function getLiveStatus(): string
    {
        if ($this->getStatus() === 'maintenance') {
            return 'maintenance';
        }

        $now = now();

        $occupied = $this->bookings()
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->where('end_time', '>=', $now)
            ->exists();

        if ($occupied) {
            return 'occupied';
        }

        $booked = $this->bookings()
            ->where('status', Booking::STATUS_APPROVED)
            ->where('end_time', '>=', $now)
            ->where('start_time', '<=', $now->copy()->addHours(2))
            ->exists();

        return $booked ? 'booked' : 'available';
    }

    // Mutator: validasi kapasitas untuk seluruh assignment Eloquent
    protected function capacity(): Attribute
    {
        return Attribute::make(
            set: function ($value) {
                $value = filter_var(
                    $value,
                    FILTER_VALIDATE_INT
                );

                if (
                    $value === false ||
                    $value < $this->minimumCapacity
                ) {
                    throw new InvalidArgumentException(
                        'Kapasitas ruangan minimal 1 orang.'
                    );
                }

                return $value;
            }
        );
    }

    // Mutator: validasi status
    protected function status(): Attribute
    {
        return Attribute::make(
            set: function ($value) {
                if (!in_array(
                    $value,
                    $this->allowedStatuses,
                    true
                )) {
                    throw new InvalidArgumentException(
                        'Status ruangan tidak valid.'
                    );
                }

                return $value;
            }
        );
    }

    // Implementasi abstract method dan polymorphism
    public function getEntitySummary(): string
    {
        return "Ruangan: {$this->name}, "
            . "Kapasitas: {$this->getCapacity()} orang";
    }
}
