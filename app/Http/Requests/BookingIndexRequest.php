<?php

namespace App\Http\Requests;

use App\Models\Booking;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filter daftar peminjaman (bookings.index & bookings.mine) lewat query string:
 * q, status, room_id, from, to (Y-m-d, tanggal mulai peminjaman).
 * Nilai yang tidak valid diabaikan (daftar tetap tampil tanpa filter itu), bukan redirect/500.
 * Rentang terbalik (to < from) ditukar agar tetap menghasilkan rentang yang benar.
 */
class BookingIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('viewAny', Booking::class);
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(array_keys(Booking::STATUS_LABELS))],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    // Daftar hanya tampilan baca: filter yang salah cukup diabaikan (lihat filters()).
    protected function failedValidation(Validator $validator): void
    {
    }

    /** @return array{q:?string,status:?string,room_id:?int,from:?string,to:?string} */
    public function filters(): array
    {
        $valid = $this->validator->valid();
        $value = fn (string $key) => isset($valid[$key]) && is_scalar($valid[$key]) && filled($valid[$key])
            ? trim((string) $valid[$key])
            : null;

        [$from, $to] = [$value('from'), $value('to')];

        if ($from !== null && $to !== null && $to < $from) {
            [$from, $to] = [$to, $from];
        }

        return [
            'q' => $value('q'),
            'status' => $value('status'),
            'room_id' => $value('room_id') !== null ? (int) $value('room_id') : null,
            'from' => $from,
            'to' => $to,
        ];
    }
}
