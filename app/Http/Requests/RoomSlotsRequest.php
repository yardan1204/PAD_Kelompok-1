<?php

namespace App\Http\Requests;

use App\Models\Booking;
use App\Models\Schedule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET rooms.slots (JSON slot 30 menit satu ruang & tanggal untuk form booking/jadwal):
 * date=YYYY-MM-DD, except = id booking yang sedang diubah (slotnya sendiri tidak ditandai).
 * Hak akses: yang boleh mengajukan booking atau membuat jadwal.
 */
class RoomSlotsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Booking::class) || $this->user()->can('create', Schedule::class);
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'except' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => 'Tanggal wajib diisi.',
            'date.date_format' => 'Tanggal harus berformat tahun-bulan-tanggal yang valid.',
        ];
    }
}
