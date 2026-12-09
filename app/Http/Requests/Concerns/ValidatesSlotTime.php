<?php

namespace App\Http\Requests\Concerns;

use App\Support\OperatingHours;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Waktu berbasis slot (R2) untuk form booking & jadwal: field `date` (Y-m-d) + `start_slot` / `end_slot` (HH:MM)
 * digabung di prepareForValidation() menjadi `start_time` / `end_time`, sehingga service tetap menerima
 * start_time & end_time seperti sebelumnya. Kiriman langsung start_time/end_time tetap diterima, dengan aturan
 * yang sama: menit 00/30 (slot config/campus.php), detik 0, hari & jam operasional, selesai > mulai.
 * Galat jam tampil di bawah field start_time (Jam mulai) / end_time (Jam selesai) dan date (Tanggal).
 */
trait ValidatesSlotTime
{
    /** Form memakai field tanggal + slot (bukan datetime langsung). */
    protected function usesSlots(): bool
    {
        return $this->hasAny(['date', 'start_slot', 'end_slot']);
    }

    protected function prepareForValidation(): void
    {
        $date = $this->input('date');
        $start = $this->input('start_slot');
        $end = $this->input('end_slot');

        if (! $this->usesSlots() || ! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return;
        }

        $this->merge([
            'start_time' => is_string($start) && preg_match('/^\d{2}:\d{2}$/', $start) ? "{$date} {$start}:00" : null,
            'end_time' => is_string($end) && preg_match('/^\d{2}:\d{2}$/', $end) ? "{$date} {$end}:00" : null,
        ]);
    }

    /** @return array<string, array<int, mixed>> */
    protected function slotTimeRules(bool $mustBeFuture): array
    {
        return [
            'date' => array_values(array_filter([
                Rule::requiredIf(fn () => $this->usesSlots()), 'nullable', 'date_format:Y-m-d',
                $mustBeFuture ? 'after_or_equal:today' : null, $this->operatingDayRule(),
            ])),
            'start_slot' => ['nullable', Rule::in(OperatingHours::startSlots())],
            'end_slot' => ['nullable', Rule::in(OperatingHours::endSlots())],
            'start_time' => array_values(array_filter([
                'required', 'date', $mustBeFuture ? 'after:now' : null, $this->slotRule(true),
            ])),
            'end_time' => ['required', 'date', 'after:start_time', $this->slotRule(false)],
        ];
    }

    /** @return array<string, string> */
    protected function slotTimeMessages(): array
    {
        $slots = $this->usesSlots();

        return [
            'date.required' => 'Tanggal wajib diisi.',
            'date.date_format' => 'Tanggal harus berformat tahun-bulan-tanggal yang valid.',
            'date.after_or_equal' => 'Tanggal tidak boleh sebelum hari ini.',
            'start_slot.in' => 'Pilih jam mulai dari daftar (' . OperatingHours::label() . ', per ' . OperatingHours::slotMinutes() . ' menit).',
            'end_slot.in' => 'Pilih jam selesai dari daftar (' . OperatingHours::label() . ', per ' . OperatingHours::slotMinutes() . ' menit).',
            'start_time.required' => $slots ? 'Jam mulai wajib dipilih.' : 'Waktu mulai wajib diisi.',
            'start_time.date' => 'Waktu mulai harus berupa tanggal dan jam yang valid.',
            'start_time.after' => 'Waktu mulai harus setelah saat ini.',
            'end_time.required' => $slots ? 'Jam selesai wajib dipilih.' : 'Waktu selesai wajib diisi.',
            'end_time.date' => 'Waktu selesai harus berupa tanggal dan jam yang valid.',
            'end_time.after' => $slots ? 'Jam selesai harus setelah jam mulai.' : 'Waktu selesai harus setelah waktu mulai.',
        ];
    }

    /** start_time / end_time (atau slot) dan date tidak ikut validated() untuk service: hanya waktu gabungannya. */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);

        return $key === null ? array_diff_key($data, array_flip(['date', 'start_slot', 'end_slot'])) : $data;
    }

    public static function closedDayMessage(): string
    {
        return 'Hari ' . OperatingHours::closedDaysLabel() . ' libur, pilih ' . OperatingHours::daysLabel() . '.';
    }

    private function operatingDayRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)
                && ! OperatingHours::isOperatingDay(CarbonImmutable::parse($value))) {
                $fail(self::closedDayMessage());
            }
        };
    }

    private function sameDayAsStart(CarbonImmutable $end): bool
    {
        try {
            return $end->isSameDay(CarbonImmutable::parse((string) $this->input('start_time')));
        } catch (\Throwable) {
            return true;
        }
    }

    private function slotRule(bool $isStart): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($isStart) {
            try {
                $at = CarbonImmutable::parse((string) $value);
            } catch (\Throwable) {
                return; // aturan "date" yang melaporkan
            }

            $label = $isStart ? 'Waktu mulai' : 'Waktu selesai';
            $minutes = $at->hour * 60 + $at->minute;

            if (! OperatingHours::isOnSlotBoundary($at)) {
                $fail("{$label} harus tepat di kelipatan " . OperatingHours::slotMinutes() . ' menit (mis. 08.00 atau 08.30).');

                return;
            }

            if (! OperatingHours::isOperatingDay($at)) {
                // Mode slot: pesan hari libur sudah tampil di field Tanggal.
                if (! $this->usesSlots()) {
                    $fail(self::closedDayMessage());
                }

                return;
            }

            $outside = $isStart
                ? $minutes < OperatingHours::openingMinutes() || $minutes > OperatingHours::closingMinutes() - OperatingHours::slotMinutes()
                : $minutes < OperatingHours::openingMinutes() + OperatingHours::slotMinutes() || $minutes > OperatingHours::closingMinutes()
                    || ! $this->sameDayAsStart($at);

            if ($outside) {
                $fail("{$label} harus dalam jam operasional " . OperatingHours::label() . ' pada hari yang sama.');
            }
        };
    }
}
