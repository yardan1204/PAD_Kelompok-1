<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesSlotTime;
use App\Models\Schedule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Form Request untuk validasi pembuatan jadwal perkuliahan atau praktikum baru.
 * Waktu: date + start_slot + end_slot (slot 30 menit, hari & jam operasional) digabung menjadi
 * start_time/end_time (ValidatesSlotTime, R2); waktu selesai harus setelah waktu mulai.
 */
class StoreScheduleRequest extends FormRequest
{
    use ValidatesSlotTime;

    public function authorize(): bool
    {
        return $this->user()->can('create', Schedule::class);
    }

    /**
     * Aturan validasi masukan form jadwal.
     */
    public function rules(): array
    {
        return [
            'room_id' => [
                'required',
                'integer',
                'exists:rooms,id',
            ],
            'title' => [
                'required',
                'string',
                'max:150',
            ],
            ...$this->slotTimeRules(mustBeFuture: false),
        ];
    }

    public function messages(): array
    {
        return [
            'room_id.required' => 'Ruang wajib dipilih.',
            'room_id.integer' => 'Ruang harus berupa pilihan yang valid.',
            'room_id.exists' => 'Ruang yang dipilih tidak ditemukan.',
            'title.required' => 'Nama kegiatan wajib diisi.',
            'title.string' => 'Nama kegiatan harus berupa teks.',
            'title.max' => 'Nama kegiatan maksimal 150 karakter.',
            ...$this->slotTimeMessages(),
        ];
    }
}
