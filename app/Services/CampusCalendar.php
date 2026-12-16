<?php

namespace App\Services;

use App\Models\Schedule;

class CampusCalendar
{
    private array $classes = [];

    private $overrides;

    public function __construct()
    {
        $this->overrides = Schedule::where('campus_key', 'like', 'class-%')->pluck('campus_key')->flip();
        // Same stable event keys as publishedEvents() in frontend/src/campus.js.
        $source = file_get_contents(base_path('frontend/src/publishedRoomSchedule.js'));
        $json = explode('export const publishedRoomSchedule = ', $source, 2)[1];
        foreach (json_decode(rtrim($json, "; \r\n"), true, flags: JSON_THROW_ON_ERROR) as $date => $events) {
            foreach ($events as [$room, $start, $end, $title]) {
                $this->classes[$date]["class-$date-$room-$start"] = compact('room', 'start', 'end', 'title');
            }
        }
    }

    public function editable(string $id): bool
    {
        $event = $this->classes[substr($id, 6, 10)][$id] ?? null;

        return $event && strtoupper($event['title']) !== 'LIBUR';
    }

    public function assertFree(string $room, string $date, string $start, string $end, ?string $except = null): void
    {
        $events = $this->classes[$date] ?? [];
        if (! $events) {
            return;
        }
        foreach ($events as $key => $event) {
            if ($key === $except || isset($this->overrides[$key])) {
                continue;
            }
            if ($room === $event['room'] && $event['start'] < $end && $event['end'] > $start) {
                CampusBookingService::fail("Jadwal ruangan berbenturan pada $date, {$event['start']}–{$event['end']}.", 409);
            }
        }
    }
}
