<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Login & logout manual (tanpa starter kit) agar view yang sudah ada tidak tertimpa. */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse|JsonResponse
    {
        if (! Auth::attempt($request->credentials(), $request->boolean('remember'))) {
            return $this->reject($request, 'Please check your username and password.', invalidCredentials: true);
        }

        // C5: akun yang dinonaktifkan admin ditolak walau password benar.
        if (! Auth::user()->isActive()) {
            Auth::logout();

            return $this->reject($request, 'Akun Anda dinonaktifkan. Hubungi admin akademik.');
        }

        if (config('access.superadmin_only') && ! Auth::user()->isSuperadmin()) {
            Auth::logout();
            return $this->reject($request, 'Akses saat ini khusus Superadmin.');
        }

        $request->session()->regenerate();

        $redirect = redirect()->intended(route('home'));

        return $request->expectsJson()
            ? response()->json(['redirect' => $redirect->getTargetUrl()])
            : $redirect;
    }

    private function reject(LoginRequest $request, string $message, bool $invalidCredentials = false): RedirectResponse|JsonResponse
    {
        $field = $request->identifierField();
        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'errors' => [$field => [$message]],
                'invalid_credentials' => $invalidCredentials,
            ], 422);
        }

        return back()->withErrors([$field => $message])
            ->with('invalid_credentials', $invalidCredentials)
            ->onlyInput($field);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
