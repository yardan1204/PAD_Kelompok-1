<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mengeluarkan user yang akunnya dinonaktifkan admin saat sesi masih berjalan.
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $roleBlocked = config('access.superadmin_only') && ! $user?->isSuperadmin();
        if ($user && (! $user->isActive() || $roleBlocked)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()
                ->route('login')
                ->withErrors(['email' => $roleBlocked ? 'Akses saat ini khusus Superadmin.' : 'Akun Anda dinonaktifkan. Hubungi admin akademik.']);
        }

        return $next($request);
    }
}
