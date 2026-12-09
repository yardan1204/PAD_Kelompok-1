<?php

namespace App\Http\Requests;

use App\Models\Room;

/**
 * GET rooms.suggest (JSON combobox "Cari ruangan"). Otorisasi & filter sama dengan rooms.index
 * (q, type, unit, min_capacity, facility), ditambah page untuk daftar "Semua ruangan".
 * - Kata kunci ternormalisasi >= 2 karakter: maksimal 8 saran (ruangan urut relevansi + fasilitas).
 * - Selain itu: semua ruang yang lolos filter lain, 20 per halaman (dimuat bertahap saat di-scroll).
 */
class RoomSuggestRequest extends RoomIndexRequest
{
    public const MIN_CHARS = 2;
    public const MAX_SUGGESTIONS = 8;
    public const MAX_FACILITIES = 3;
    public const PER_PAGE = 20;

    public function rules(): array
    {
        return parent::rules() + [
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'q.string' => 'Kata kunci harus berupa teks.',
            'q.max' => 'Kata kunci maksimal 100 karakter.',
        ];
    }

    public function term(): string
    {
        return trim((string) $this->validated('q'));
    }

    /** Mode saran (kata kunci cukup panjang) atau daftar semua ruang. */
    public function isSearch(): bool
    {
        return mb_strlen(Room::normalizeTerm($this->term())) >= self::MIN_CHARS;
    }

    public function page(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }
}
