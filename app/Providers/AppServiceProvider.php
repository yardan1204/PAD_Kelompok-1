<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\User;
use App\Services\ModuleAccess;
use Illuminate\Support\Facades\View;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use App\Strategies\UtilizationCalculatorContext;
use App\Strategies\ClassroomUtilizationStrategy;
use App\Strategies\LaboratoryUtilizationStrategy;
use App\Strategies\UtilizationStrategyInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Pola Desain Pendukung (Strategy Pattern):
        // Mendaftarkan seluruh implementasi strategi utilisasi konkret ke dalam UtilizationCalculatorContext.
        // Jika terdapat tipe ruangan baru (misal: auditorium), cukup buat class strateginya dan tambahkan di array ini.
        $this->app->bind(UtilizationCalculatorContext::class, function ($app) {
            $strategies = [
                $app->make(ClassroomUtilizationStrategy::class),
                $app->make(LaboratoryUtilizationStrategy::class),
                $app->make(\App\Strategies\AuditoriumUtilizationStrategy::class),
            ];

            return new UtilizationCalculatorContext($strategies);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.partials.notifications', function ($view) {
            $user = auth()->user();
            $updates = collect();
            if ($user && ModuleAccess::allows('bookings.show')) {
                $updates = Booking::with('room')
                    ->when($user->hasRole(User::ROLE_BORROWER),
                        fn ($query) => $query->where('user_id', $user->id)
                            ->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_REJECTED]),
                        fn ($query) => $query->where('status', Booking::STATUS_PENDING))
                    ->latest('updated_at')->orderByDesc('id')->limit(5)->get();
            }
            $view->with('updates', $updates);
        });

        // Data mentah dashboard (JSON) hanya untuk pengelola, admin, dan pimpinan.
        Gate::define(
            'view-utilization-data',
            fn (User $user) => $user->hasRole(User::ROLE_LAB_HEAD, User::ROLE_ADMIN, User::ROLE_LEADER)
        );

        // Batas percobaan; lewat batas -> kembali ke form dengan pesan (bukan halaman 429 polos).
        $tooMany = fn (string $message) => fn (Request $request) => back()
            ->withInput($request->except('password'))
            ->withErrors(['throttle' => $message]);

        RateLimiter::for('login', function (Request $request) use ($tooMany) {
            $identifier = $request->input('username', $request->input('email'));
            $username = is_string($identifier) ? Str::lower(Str::before($identifier, '@')) : '';
            $message = 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.';

            return Limit::perMinute(5)->by($username . '|' . $request->ip())
                ->response(fn (Request $request, array $headers) => $request->expectsJson()
                    ? response()->json(['message' => $message], 429, $headers)
                    : $tooMany($message)($request));
        });

        RateLimiter::for('booking-store', fn (Request $request) => Limit::perMinute(10)
            ->by((string) ($request->user()?->id ?? $request->ip()))
            ->response($tooMany('Terlalu banyak pengajuan dalam 1 menit. Coba lagi sebentar lagi.')));

        RateLimiter::for('qr-scan', fn (Request $request) => Limit::perMinute(20)
            ->by((string) ($request->user()?->id ?? $request->ip()))
            ->response($tooMany('Terlalu banyak percobaan scan QR. Coba lagi dalam 1 menit.')));
    }
}
