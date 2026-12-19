<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Schema;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Schema::defaultStringLength(191);

        // Named limiters keep their own counters. Plain "throttle:N,M" shares
        // one per-IP counter across every guest route, so e.g. a few logins
        // from one office network would block "Resend code" for everyone.
        // Limits are unchanged from the previous throttle:N,M values.
        RateLimiter::for('auth-login', fn (Request $request) =>
            Limit::perMinute(10)->by('auth-login:' . $request->ip()));

        RateLimiter::for('auth-otp-verify', fn (Request $request) =>
            Limit::perMinute(10)->by('auth-otp-verify:' . $request->ip()));

        RateLimiter::for('auth-otp-resend', fn (Request $request) =>
            Limit::perHour(5)->by('auth-otp-resend:' . $request->ip()));

        RateLimiter::for('auth-register', fn (Request $request) =>
            Limit::perMinute(10)->by('auth-register:' . $request->ip()));

        RateLimiter::for('invite-create', fn (Request $request) =>
            Limit::perHour(10)->by('invite-create:' . $request->user()?->id));

        RateLimiter::for('invite-validate', fn (Request $request) =>
            Limit::perMinute(30)->by('invite-validate:' . $request->ip()));
    }
}
