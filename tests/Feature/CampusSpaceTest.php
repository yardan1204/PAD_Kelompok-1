<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use App\Services\CampusDoorService;
use Database\Seeders\CampusSpaceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CampusSpaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_published_slot_is_only_released_after_authorized_cancellation(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 9, 15)->setTime(8, 0));
        $this->seed(CampusSpaceSeeder::class);
        $admin = User::where('campus_key', 'demo-admin')->firstOrFail();
        $super = User::where('campus_key', 'demo')->firstOrFail();
        $event = ['date' => '2026-09-16', 'roomId' => 'TULT-0805', 'title' => 'SM-SIMBI', 'start' => '17:00', 'end' => '21:30'];
        $draft = ['id' => 'CS-TEST', 'version' => 0, 'item' => ['title' => 'Presentasi', 'end' => '18:00', 'participants' => 20, 'status' => 'pending', 'documents' => []] + $event];
        $change = ['changes' => [['kind' => 'schedules', 'after' => ['id' => 'class-2026-09-16-TULT-0805-17:00', 'state' => 'cancelled'] + $event]]];
        $this->actingAs($admin)->postJson('/campus-api/bookings', $draft)->assertStatus(409);
        $this->postJson('/campus-api/catalog', $change)->assertForbidden();
        $this->actingAs($super)->postJson('/campus-api/catalog', $change)->assertOk();
        $this->actingAs($admin)->postJson('/campus-api/bookings', $draft)->assertOk();
    }

    public function test_approval_and_daily_attendance_are_scoped_to_booking_and_user(): void
    {
        Http::preventStrayRequests();
        Storage::fake('local');
        $this->seed(CampusSpaceSeeder::class);
        $this->travelTo(now('Asia/Jakarta')->setDate(2030, 1, 7)->setTime(8, 30));
        $owner = User::where('campus_key', 'demo-mahasiswa')->firstOrFail();
        $guest = User::where('campus_key', 'demo-dosen')->firstOrFail();
        $admin = User::where('campus_key', 'demo-admin')->firstOrFail();
        $room = Room::where('code', 'TULT-0805')->firstOrFail();
        $url = '/campus-api/bookings';
        $this->getJson('/campus-api/session')->assertUnauthorized();
        $this->actingAs($owner)->getJson('/campus-api/session')->assertJsonCount(17, 'catalog.rooms');
        $doc = $this->call('POST', '/campus-api/documents?name=test.pdf', [], [], [], ['CONTENT_TYPE' => 'application/pdf', 'HTTP_ACCEPT' => 'application/json'], '%PDF-1.4')->assertOk()->json();
        $this->actingAs($guest)->getJson('/campus-api/documents/'.$doc['key'])->assertNotFound();
        $item = ['status' => 'pending', 'title' => 'Praktikum', 'roomId' => $room->code, 'participants' => 20,
            'date' => '2030-01-07', 'endDate' => '2030-01-07', 'start' => '09:00', 'end' => '10:00',
            'practicum' => false, 'contactName' => 'Pemohon', 'contactId' => '1234', 'contactPhone' => '08123456789', 'documents' => [$doc]];
        $id = 'CS-12345678';
        $this->actingAs($owner)->postJson($url, compact('id', 'item') + ['version' => 0])->assertOk();
        $decision = compact('id') + ['version' => 1, 'item' => ['status' => 'approved']];
        $this->postJson($url, $decision)->assertForbidden();
        $this->actingAs($admin)->postJson($url, $decision)->assertOk();
        $this->postJson($url, ['id' => 'CS-456', 'version' => 0, 'item' => ['documents' => []] + $item])->assertStatus(409);
        $scan = ['id' => $id, 'mode' => 'attendance', 'qr' => $room->qr_token];
        $this->actingAs($owner)->postJson('/campus-api/scan', $scan)->assertForbidden();
        $this->travel(30)->minutes();
        $this->actingAs($guest)->postJson('/campus-api/scan', ['mode' => 'unlock'] + $scan)->assertForbidden();
        $this->postJson('/campus-api/scan', $scan)->assertOk();
        $this->postJson('/campus-api/scan', $scan)->assertStatus(409);
        $this->actingAs($owner)->postJson('/campus-api/scan', $scan)->assertOk();
        $this->travel(15)->minutes();
        $this->postJson('/campus-api/scan', ['checkout' => true] + $scan)->assertOk();
        $this->travel(10)->minutes();
        $this->actingAs($guest)->postJson('/campus-api/scan', ['checkout' => true] + $scan)->assertOk();
        $this->actingAs($admin)->getJson('/campus-api/session')->assertOk()
            ->assertJsonPath('bookings.0.participants', 20)->assertJsonCount(1, 'bookings.0.participantVisits')
            ->assertJsonPath('bookings.0.participantVisits.0.accountId', 'demo-dosen')
            ->assertJsonPath('bookings.0.checkIns.0.doorEvidence', 'attendance')
            ->assertJsonPath('bookings.0.status', 'completed');
    }

    public function test_approved_booking_can_be_revoked_and_unlock_requires_owner_and_matching_log(): void
    {
        $this->seed(CampusSpaceSeeder::class);
        $this->travelTo(now('Asia/Jakarta')->setDate(2030, 1, 7)->setTime(8, 30));
        $admin = User::where('campus_key', 'demo-admin')->firstOrFail();
        $this->actingAs($admin);
        $room = Room::where('code', 'TULT-0805')->firstOrFail();
        $url = '/campus-api/bookings';
        $item = ['status' => 'pending', 'title' => 'Kelas', 'roomId' => $room->code, 'participants' => 20,
            'date' => '2030-01-07', 'start' => '09:00', 'end' => '10:00', 'documents' => []];
        foreach (['CS-FIRST', 'CS-SECOND'] as $id) {
            $this->postJson($url, compact('id', 'item') + ['version' => 0])->assertOk();
            $this->postJson($url, compact('id') + ['version' => 1, 'item' => ['status' => 'approved']])->assertOk();
            if ($id === 'CS-FIRST') {
                $this->postJson($url, compact('id') + ['version' => 2, 'item' => ['status' => 'rejected', 'rejectionReason' => 'Ganti jadwal']])->assertOk();
            }
        }
        $this->travel(31)->minutes();
        $file = tempnam(sys_get_temp_dir(), 'campus');
        try {
            file_put_contents($file, json_encode([['code' => $room->code, 'id' => 42, 'apiKey' => 'test']]));
            config(['campus_doors.doors_file' => $file, 'campus_doors.url' => 'https://example.test', 'campus_doors.evidence_url' => 'https://example.test/log']);
            $ref = null;
            $ms = now()->getTimestampMs();
            Http::preventStrayRequests();
            Http::fake([
                'https://example.test/api/doors/42/unlock' => function ($request) use (&$ref) {
                    $ref = $request->header('X-Campus-Scan')[0];

                    return Http::response(['id' => 42, 'locked' => false, 'remainingMs' => 5000]);
                },
                'https://example.test/log' => function ($request) use (&$ref, $ms) {
                    $this->assertSame([$ref], $request['refs']);

                    return Http::response(['events' => [['scan_ref' => $ref, 'event' => 'unlock', 'occurred_ms' => $ms]]]);
                },
            ]);
            $scan = ['mode' => 'unlock', 'qr' => $room->qr_token];
            $this->postJson('/campus-api/scan', ['id' => 'CS-FIRST'] + $scan)->assertForbidden();
            $this->postJson('/campus-api/scan', ['id' => 'CS-SECOND'] + $scan)->assertOk()->assertJsonPath('bookings.0.checkIns.0.doorEvidence', 'waiting');
            $this->travel(6)->seconds();
            $this->getJson('/campus-api/session')->assertOk()->assertJsonPath('bookings.0.checkIns.0.doorEvidence', 'ghost');
        } finally {
            unlink($file);
        }
    }

    public function test_only_matched_unlock_without_handle_counts_as_ghost(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'campus');
        try {
            file_put_contents($file, json_encode([['code' => 'R1', 'id' => 42, 'apiKey' => 'test']]));
            config(['campus_doors.doors_file' => $file, 'campus_doors.evidence_url' => 'https://example.test/log']);
            $ms = now()->getTimestampMs();
            Http::fake(['https://example.test/log' => Http::response(['events' => [
                ['scan_ref' => 'one', 'event' => 'unlock', 'occurred_ms' => $ms - 9000],
                ['scan_ref' => 'two', 'event' => 'unlock', 'occurred_ms' => $ms - 9000],
                ['scan_ref' => 'two', 'event' => 'handle_open', 'occurred_ms' => $ms - 6000],
                ['scan_ref' => 'three', 'event' => 'unlock', 'occurred_ms' => $ms - 1000],
            ]])]);
            $visits = array_map(fn ($ref) => ['doorId' => 42, 'scanRef' => $ref], ['one', 'two', 'three', 'four']);
            $rows = app(CampusDoorService::class)->enrich($visits);
            $this->assertSame(['ghost', 'opened', 'waiting', 'unknown'], array_column($rows, 'doorEvidence'));
        } finally {
            unlink($file);
        }
    }
}
