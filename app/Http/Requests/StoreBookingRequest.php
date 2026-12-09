<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesSlotTime;
use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Pengajuan booking oleh user login. Nama & peran pemohon tidak diisi bebas,
 * melainkan diambil dari akun yang login di BookingService::submitBooking.
 * Waktu: date + start_slot + end_slot (form) digabung menjadi start_time/end_time (ValidatesSlotTime, R2).
 */
class StoreBookingRequest extends FormRequest
{
    use ValidatesSlotTime;

    public function authorize(): bool
    {
        return $this->user()->can('create', Booking::class);
    }

    public function rules(): array
    {
        return [
            'room_id' => [
                'required',
                'integer',
                'exists:rooms,id',
            ],
            'participant_count' => [
                'required',
                'integer',
                'min:1',
            ],
            // D3: tidak boleh di masa lalu (dicek ulang di BookingService). Slot 30 menit dalam jam operasional.
            ...$this->slotTimeRules(mustBeFuture: true),
            'purpose' => [
                'required',
                'string',
                'max:255',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'room_id.required' => 'Ruang wajib dipilih.',
            'room_id.integer' => 'Ruang harus berupa pilihan yang valid.',
            'room_id.exists' => 'Ruang yang dipilih tidak ditemukan.',
            'participant_count.required' => 'Jumlah peserta wajib diisi.',
            'participant_count.integer' => 'Jumlah peserta harus berupa bilangan bulat.',
            'participant_count.min' => 'Jumlah peserta minimal 1 orang.',
            ...$this->slotTimeMessages(),
            'purpose.required' => 'Keperluan peminjaman wajib diisi.',
            'purpose.string' => 'Keperluan peminjaman harus berupa teks.',
            'purpose.max' => 'Keperluan peminjaman maksimal 255 karakter.',
        ];
    }
}
