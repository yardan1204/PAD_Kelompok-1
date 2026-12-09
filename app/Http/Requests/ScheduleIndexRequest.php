<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query string kalender Jadwal Ruangan: month=YYYY-MM, date=YYYY-MM-DD, room_id.
 * Nilai yang formatnya salah TIDAK menggagalkan halaman (tanpa redirect/500): nilai itu
 * diabaikan sehingga kalender kembali ke bulan berjalan / semua ruang.
 */
class ScheduleIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'month' => ['nullable', 'date_format:Y-m', 'after_or_equal:2000-01', 'before_or_equal:2100-12'],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
        ];
    }

    // Kalender hanya tampilan baca: query yang salah cukup diabaikan (lihat filters()).
    protected function failedValidation(Validator $validator): void
    {
    }

    /** Tanggal terpilih (detail kegiatan), null bila tidak ada / tidak valid. */
    public function selectedDate(): ?CarbonInterface
    {
        $date = $this->validValue('date');

        return $date ? CarbonImmutable::createFromFormat('!Y-m-d', $date) : null;
    }

    /** Bulan yang ditampilkan: dari date, lalu month, lalu bulan berjalan. */
    public function month(): CarbonInterface
    {
        if ($date = $this->selectedDate()) {
            return $date->startOfMonth();
        }

        $month = $this->validValue('month');

        return $month
            ? CarbonImmutable::createFromFormat('!Y-m', $month)
            : CarbonImmutable::now()->startOfMonth();
    }

    public function roomId(): ?int
    {
        $roomId = $this->validValue('room_id');

        return $roomId === null ? null : (int) $roomId;
    }

    private function validValue(string $key): mixed
    {
        $value = $this->validator->valid()[$key] ?? null;

        return filled($value) && is_scalar($value) ? $value : null;
    }
}
