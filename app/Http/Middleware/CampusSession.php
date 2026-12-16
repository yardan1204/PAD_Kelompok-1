<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class CampusSession
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()?->isActive()) {
            return response()->json(['error' => 'Silakan masuk kembali.'], 401);
        }
        $response = $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
