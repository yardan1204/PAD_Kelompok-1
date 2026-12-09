<?php

namespace App\Services;

use App\Models\AcademicUnit;
use App\Models\Facility;
use App\Models\Room;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Filter faset Jelajahi Ruangan (render awal rooms.index & GET rooms.facets memakai data yang sama).
 * Jumlah ruang per opsi dihitung dengan semua filter aktif KECUALI dimensinya sendiri (faceted search),
 * sehingga pengguna tetap bisa berpindah pilihan dalam satu dimensi. Satu query agregat per dimensi
 * lewat Room::scopeFilter() (tanpa memuat model ruang, tanpa N+1).
 */
class RoomFacetService
{
    /**
     * @param array{q?:?string,type?:?string,unit?:?int,min_capacity?:?int,facility?:?string} $filters
     * @return array{types: list<array{value:string,label:string,count:int}>,
     *               units: list<array{value:int,label:string,count:int}>,
     *               facilities: list<array{value:string,label:string,count:int}>,
     *               capacity: array{min:?int,max:?int}, total:int}
     */
    public function facets(array $filters): array
    {
        $without = fn (string $dimension) => Room::query()->filter(Arr::except($filters, $dimension));

        $typeCounts = $without('type')
            ->selectRaw('type as value, COUNT(*) as total')
            ->groupBy('type')
            ->pluck('total', 'value');

        $unitCounts = $without('unit')
            ->selectRaw('academic_unit_id as value, COUNT(*) as total')
            ->groupBy('academic_unit_id')
            ->pluck('total', 'value');

        $facilityCounts = Facility::query()
            ->whereIn('room_id', $without('facility')->select('rooms.id'))
            ->selectRaw('name as value, COUNT(DISTINCT room_id) as total')
            ->groupBy('name')
            ->pluck('total', 'value');

        $capacity = $without('min_capacity')
            ->selectRaw('MIN(capacity) as min_capacity, MAX(capacity) as max_capacity')
            ->toBase()
            ->first();

        return [
            'types' => $this->options(
                collect(Room::TYPE_LABELS)->map(fn (string $label, string $value) => compact('value', 'label')),
                $typeCounts
            ),
            'units' => $this->options(
                AcademicUnit::orderBy('name')->get(['id', 'name'])
                    ->map(fn (AcademicUnit $unit) => ['value' => $unit->id, 'label' => (string) $unit->name]),
                $unitCounts
            ),
            'facilities' => $this->options(
                Facility::query()->distinct()->orderBy('name')->pluck('name')
                    ->map(fn (string $name) => ['value' => $name, 'label' => $name]),
                $facilityCounts
            ),
            'capacity' => [
                'min' => $capacity?->min_capacity !== null ? (int) $capacity->min_capacity : null,
                'max' => $capacity?->max_capacity !== null ? (int) $capacity->max_capacity : null,
            ],
            'total' => Room::query()->filter($filters)->count(),
        ];
    }

    /** Opsi + jumlah; opsi berjumlah 0 dipindah ke bawah (urutan asli dipertahankan di tiap kelompok). */
    private function options(Collection $options, Collection $counts): array
    {
        return $options
            ->map(fn (array $option) => $option + ['count' => (int) ($counts[$option['value']] ?? 0)])
            ->values()
            ->sortBy(fn (array $option, int $index) => [$option['count'] === 0 ? 1 : 0, $index])
            ->values()
            ->all();
    }
}
