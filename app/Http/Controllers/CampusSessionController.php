<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CampusCatalog;
use App\Services\CampusSessionService;
use App\Support\CampusIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class CampusSessionController extends Controller
{
    public function login(Request $request)
    {
        $input = $request->validate(['username' => 'required|string|max:255', 'password' => 'required|string|max:256', 'remember' => 'sometimes|boolean']);
        $name = strtolower(trim($input['username']));
        $key = ['superadmin' => 'demo', 'admin' => 'demo-admin', 'mahasiswa' => 'demo-mahasiswa', 'dosen' => 'demo-dosen'][$name] ?? null;
        $user = $key ? User::where('campus_key', $key)->first() : User::where('email', $name)->first();
        if (! $user || ! Hash::check($input['password'], $user->password) || ! $user->isActive()) {
            return response()->json(['error' => 'Username, email, atau kata sandi salah.'], 401);
        }
        Auth::login($user, (bool) ($input['remember'] ?? false));
        $request->session()->regenerate();

        return response()->json(['id' => CampusIdentity::id($user)]);
    }

    public function session(Request $request, CampusSessionService $sessions, CampusCatalog $catalog)
    {
        $user = $request->user();

        return response()->json(['user' => CampusIdentity::profile($user), 'bookings' => $sessions->bookings($user), 'catalog' => $catalog->read($user)]);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json(['ok' => true]);
    }
}
