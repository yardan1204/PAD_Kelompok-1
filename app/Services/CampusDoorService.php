<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class CampusDoorService
{
    public function unlock(string $roomCode, string $scanRef): int
    {
        $path = config('campus_doors.doors_file');
        $doors = $path && is_readable($path) ? json_decode(file_get_contents($path), true) : [];
        $door = collect($doors)->firstWhere('code', $roomCode);
        abort_unless(is_numeric($door['id'] ?? null) && ! empty($door['apiKey']), 503, 'Pintu ruangan belum terhubung ke Seyven.');
        $id = (int) $door['id'];
        $url = rtrim(config('campus_doors.url'), '/').'/api/doors/'.$id.'/unlock';
        try {
            $response = Http::withoutRedirecting()->timeout(5)->withHeaders([
                'X-API-Key' => $door['apiKey'],
                'X-Campus-Scan' => $scanRef,
            ])->post($url);
        } catch (ConnectionException) {
            abort(502, 'Seyven belum mengonfirmasi unlock. Tunggu 30 detik sebelum mencoba kembali.');
        }
        abort_unless($response->successful() && $response->json('id') === $id &&
            $response->json('locked') === false && $response->json('remainingMs') > 0,
            502, 'Seyven belum mengonfirmasi unlock. Tunggu 30 detik sebelum mencoba kembali.');

        return $id;
    }

    /** Resolve door evidence for a collection of visits in batches, never by matching timestamps alone. */
    public function enrich(array $visits): array
    {
        $refs = collect($visits)->pluck('scanRef')->filter()->unique();
        if ($refs->isEmpty()) {
            return $visits;
        }
        $path = config('campus_doors.doors_file');
        $doors = $path && is_readable($path) ? json_decode(file_get_contents($path), true) : [];
        $now = now()->getTimestampMs();
        $events = [];
        foreach ($doors as $door) {
            $references = collect($visits)->where('doorId', $door['id'])->pluck('scanRef')->filter()->unique();
            foreach ($references->chunk(80) as $chunk) {
                try {
                    $response = Http::withoutRedirecting()->timeout(5)->withHeaders([
                        'X-Seyven-Door' => (string) $door['id'], 'X-API-Key' => $door['apiKey'],
                    ])->post(config('campus_doors.evidence_url'), ['refs' => $chunk->values()->all()]);
                } catch (ConnectionException) {
                    continue;
                }
                if (! $response->successful()) {
                    continue;
                }
                foreach ($response->json('events', []) as $row) {
                    $events[$door['id']][$row['scan_ref']][$row['event']] = (int) $row['occurred_ms'];
                }
            }
        }
        foreach ($visits as &$visit) {
            if (empty($visit['scanRef'])) {
                continue;
            }
            $log = $events[$visit['doorId']][$visit['scanRef']] ?? [];
            $visit['doorEvidence'] = 'unknown';
            if (! isset($log['unlock'])) {
                continue;
            }
            $until = min($log['unlock'] + 5000, $visit['checkedOutAt'] ?? PHP_INT_MAX);
            $opened = $log['handle_open'] ?? null;
            if ($opened !== null && $opened >= $log['unlock'] && $opened <= $until) {
                $visit['doorEvidence'] = 'opened';
                $visit['handleOpenedAt'] = $opened;
            } else {
                $visit['doorEvidence'] = $now < $until ? 'waiting' : 'ghost';
            }
        }

        return $visits;
    }

    public function evidence(array $visit): array
    {
        return $this->enrich([$visit])[0];
    }
}
