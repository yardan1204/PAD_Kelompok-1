<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Services\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Dashboard sesuai role. Pengelola, admin, dan pimpinan melihat ringkasan ruang + antrean
 * persetujuan; peminjam melihat ringkasan peminjamannya. Laporan utilisasi ada di
 * dashboard.utilization (UtilizationDashboardController).
 */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard): View
    {
        $user = $request->user();

        if (! $request->routeIs('dashboard.borrower') && $user->can('viewAll', Booking::class)) {
            $input = $request->validate(['date' => 'nullable|date_format:Y-m-d']);
            $day = Carbon::parse($input['date'] ?? 'today')->startOfDay();

            $view = $request->routeIs('dashboard.admin') && $user->hasRole($user::ROLE_ADMIN)
                ? 'dashboard.admin'
                : 'dashboard.manager';

            return view($view, $dashboard->manager($day));
        }

        return view('dashboard.borrower', $dashboard->borrower($user));
    }
}
