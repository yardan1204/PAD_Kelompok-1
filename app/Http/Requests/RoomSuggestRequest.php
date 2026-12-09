<?php

namespace App\Http\Requests;

use App\Models\Room;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET rooms.suggest?q=.. (JSON combobox "Cari ruangan"). Otorisasi sama dengan rooms.index.
 */
class RoomSuggestRequest extends FormRequest
{
    public const MIN_CHARS = 2;
    public const MAX_SUGGESTIONS = 8;
    public const MAX_FACILITIES = 3;

    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Room::class);
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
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
}
