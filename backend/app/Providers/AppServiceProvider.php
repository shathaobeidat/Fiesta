<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Numeric-only {id} route parameters (anything else is a 404, not an error).
        Route::pattern('id', '[0-9]+');

        // Password reset emails link to the React app's "Choose a new password" page.
        // Only the token travels in the link (the customer types their email there).
        ResetPassword::createUrlUsing(fn ($user, string $token) => config('fiesta.frontend_url').'/reset-password?token='.urlencode($token));

        // Admin login: 5 attempts per minute for each email + IP pair.
        RateLimiter::for('admin-login', function (Request $request) {
            $key = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($key)->response(function () {
                return response()->json([
                    'message' => 'Too many sign-in attempts. Please wait a minute and try again.',
                ], 429);
            });
        });

        // Customer sign-in / sign-up: 5 attempts per minute for each email + IP pair.
        RateLimiter::for('customer-auth', function (Request $request) {
            $key = strtolower((string) $request->input('email')).'|'.$request->ip();

            return Limit::perMinute(5)->by($key)->response(fn () => response()->json([
                'message' => 'Too many attempts. Please wait a minute and try again.',
            ], 429));
        });

        // Public customer catalog (browsing, availability, price quotes).
        RateLimiter::for('public-api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user()?->id ?: $request->ip());
        });

        // AI Planner: every analysis / generation is a paid AI request.
        RateLimiter::for('planner-ai', function (Request $request) {
            return Limit::perHour(30)->by($request->user()?->id ?: $request->ip());
        });

        // General limit for the admin API.
        RateLimiter::for('admin-api', function (Request $request) {
            return Limit::perMinute(240)->by($request->user()?->id ?: $request->ip());
        });
    }
}
