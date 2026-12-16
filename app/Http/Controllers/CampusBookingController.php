<?php

namespace App\Http\Controllers;

use App\Services\CampusBookingService;
use App\Services\CampusSessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CampusBookingController extends Controller
{
    public function mutate(Request $request, CampusBookingService $service, CampusSessionService $session)
    {
        $service->mutate($request->user(), $request->json()->all());

        return response()->json(['bookings' => $session->bookings($request->user())]);
    }

    public function upload(Request $request)
    {
        $user = $request->user();
        $manager = CampusBookingService::manager($user);
        $limit = $manager ? 1048576 : 10485760;
        if ((int) $request->header('Content-Length') > $limit) {
            CampusBookingService::fail('Dokumen terlalu besar.', 413);
        }
        $bytes = $request->getContent();
        if ($bytes === '' || strlen($bytes) > $limit) {
            CampusBookingService::fail('Ukuran dokumen tidak valid.', 413);
        }
        $mime = match (true) {
            str_starts_with($bytes, '%PDF-') => 'application/pdf',
            $manager && str_starts_with($bytes, "\xff\xd8\xff") => 'image/jpeg',
            $manager && str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => 'image/png',
            default => null,
        };
        if (! $mime) {
            CampusBookingService::fail('Format dokumen tidak didukung.');
        }
        $name = $request->query('name', 'surat.pdf');
        if (! is_string($name)) {
            CampusBookingService::fail('Nama dokumen tidak valid.');
        }
        $name = mb_substr(basename(str_replace('\\', '/', $name)), 0, 200);
        $id = (string) Str::uuid();
        $path = 'campus-documents/'.$id;
        $disk = Storage::disk('local');
        if (! $disk->put($path, $bytes)) {
            CampusBookingService::fail('Dokumen gagal disimpan.', 500);
        }
        try {
            DB::table('campus_documents')->insert(['id' => $id, 'user_id' => $user->id, 'name' => $name, 'mime' => $mime, 'bytes' => strlen($bytes)]);
        } catch (\Throwable $error) {
            $disk->delete($path);
            throw $error;
        }

        return response()->json(['key' => $id, 'name' => $name]);
    }

    public function document(Request $request, string $id)
    {
        $user = $request->user();
        $disk = Storage::disk('local');
        $path = 'campus-documents/'.$id;
        $doc = DB::table('campus_documents')->where('id', $id)->first();
        if (! $doc || ((int) $doc->user_id !== (int) $user->id && ! CampusBookingService::manager($user))) {
            CampusBookingService::fail('Dokumen tidak ditemukan.', 404);
        }
        if ($request->isMethod('DELETE')) {
            if ((int) $doc->user_id !== (int) $user->id) {
                CampusBookingService::fail('Dokumen hanya dapat dihapus oleh pemilik.', 403);
            }
            if (DB::table('campus_documents')->where('id', $id)->whereNull('booking_id')->delete()) {
                $disk->delete($path);
            }

            return response()->json(['ok' => true]);
        }
        if (! $disk->exists($path)) {
            CampusBookingService::fail('Dokumen tidak ditemukan.', 404);
        }

        return $disk->response($path, $doc->name, ['Content-Type' => $doc->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
