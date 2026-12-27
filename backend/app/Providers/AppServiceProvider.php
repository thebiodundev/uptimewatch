<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        RateLimiter::for('login', function (Request $request): array {
            $email = Str::transliterate(Str::lower(trim((string) $request->input('email', ''))));
            $ip = (string) $request->ip();

            $tooManyAttemptsResponse = static fn (Request $req, array $headers) => response()->json([
                'message' => 'Too many login attempts. Please try again later.',
            ], 429, $headers);

            return [
                Limit::perMinute(5)
                    ->by($email.'|'.$ip)
                    ->response($tooManyAttemptsResponse),
                Limit::perMinute(20)
                    ->by('ip:'.$ip)
                    ->response($tooManyAttemptsResponse),
            ];
        });
    }
}
