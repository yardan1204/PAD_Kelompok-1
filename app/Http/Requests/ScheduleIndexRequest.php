<?php

namespace App\Http\Requests;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query string kalender Jadwal Ruangan: month=YYYY-MM (bisa dibagikan), room_id.
 * Tanpa JavaScript, dropdown Bulan & Tahun terkirim sebagai m=1..12 & y=YYYY dan digabung menjadi month.
 * Nilai yang tidak valid diabaikan (tanpa redirect/500): kembali ke bulan berjalan / belum ada ruang terpilih.
 * Parameter lama `date` tidak dipakai lagi (detail tanggal memakai anchor #hari-YYYY-MM-DD).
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
            'm' => ['nullable', 'integer', 'between:1,12'],
            'y' => ['nullable', 'integer', 'between:2000,2100'],
            'room_id' => ['nullable', 'integer', 'exists:rooms,id'],
        ];
    }

    // Kalender hanya tampilan baca: query yang salah cukup diabaikan.
    protected function failedValidation(Validator $validator): void
    {
    }

    /** Bulan yang ditampilkan: ?month, lalu ?m & ?y, lalu bulan berjalan. */
    public function month(): CarbonInterface
    {
        if ($month = $this->validValue('month')) {
            return CarbonImmutable::createFromFormat('!Y-m', $month);
        }

        $m = $this->validValue('m');
        $y = $this->validValue('y');

        return $m !== null && $y !== null
            ? CarbonImmutable::create((int) $y, (int) $m, 1)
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
