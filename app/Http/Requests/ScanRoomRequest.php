<?php

namespace App\Http\Requests;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Tombol konfirmasi check-in / check-out di halaman scan (R3): confirm_token sekali pakai dari halaman konfirmasi.
 * Kepemilikan, kedaluwarsa, dan status booking dicek BookingService::confirmScan.
 */
class ScanRoomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('scan', Booking::class);
    }

    public function rules(): array
    {
        return [
            'confirm_token' => ['required', 'string', 'size:40'],
        ];
    }

    public function messages(): array
    {
        return [
            'confirm_token.required' => 'Konfirmasi tidak valid. Pindai ulang QR ruangan untuk melanjutkan.',
            'confirm_token.size' => 'Konfirmasi tidak valid. Pindai ulang QR ruangan untuk melanjutkan.',
        ];
    }
}
