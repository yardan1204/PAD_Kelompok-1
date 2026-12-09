<?php

namespace App\Http\Requests;

use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * GET bookings.availability (JSON untuk combobox ruang di form peminjaman):
 * start, end (slot yang dicek bentrok), q (kata kunci). Kapasitas minimal tidak dipakai lagi (R2).
 * Hak akses sama dengan bookings.create (BookingPolicy::create).
 */
class BookingAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Booking::class);
    }

    public function rules(): array
    {
        return [
            'start' => ['nullable', 'date', 'required_with:end'],
            'end' => ['nullable', 'date', 'required_with:start', 'after:start'],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'start.date' => 'Waktu mulai harus berupa tanggal dan jam yang valid.',
            'end.date' => 'Waktu selesai harus berupa tanggal dan jam yang valid.',
            'end.after' => 'Waktu selesai harus setelah waktu mulai.',
            'q.max' => 'Kata kunci maksimal 100 karakter.',
        ];
    }

    /** @return array{q:?string,start:?CarbonImmutable,end:?CarbonImmutable} */
    public function filters(): array
    {
        return [
            'q' => $this->validated('q'),
            'start' => $this->validated('start') ? CarbonImmutable::parse($this->validated('start')) : null,
            'end' => $this->validated('end') ? CarbonImmutable::parse($this->validated('end')) : null,
        ];
    }
}
