<?php

namespace App\Providers;

use App\Services\AdvancedMonitoring\CurlSafeContentFetcher;
use App\Services\AdvancedMonitoring\DnsLookupInterface;
use App\Services\AdvancedMonitoring\HttpRdapClient;
use App\Services\AdvancedMonitoring\NativeDnsLookup;
use App\Services\AdvancedMonitoring\NativeSslInspector;
use App\Services\AdvancedMonitoring\RdapClientInterface;
use App\Services\AdvancedMonitoring\SafeContentFetcherInterface;
use App\Services\AdvancedMonitoring\SslInspectorInterface;
use App\Services\Monitoring\CurlHttpProbeClient;
use App\Services\Monitoring\DnsResolver;
use App\Services\Monitoring\HttpProbeClient;
use App\Services\Monitoring\NativeDnsResolver;
use App\Services\Notifications\LaravelHttpTelegramClient;
use App\Services\Notifications\TelegramClient;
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
        $this->app->bind(DnsResolver::class, NativeDnsResolver::class);
        $this->app->bind(HttpProbeClient::class, CurlHttpProbeClient::class);
        $this->app->bind(TelegramClient::class, LaravelHttpTelegramClient::class);
        $this->app->bind(SslInspectorInterface::class, NativeSslInspector::class);
        $this->app->bind(RdapClientInterface::class, HttpRdapClient::class);
        $this->app->bind(DnsLookupInterface::class, NativeDnsLookup::class);
        $this->app->bind(SafeContentFetcherInterface::class, CurlSafeContentFetcher::class);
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

        RateLimiter::for('monitor-check-now', function (Request $request): Limit {
            $monitorParam = $request->route('monitor');
            $monitorId = is_object($monitorParam) && isset($monitorParam->id)
                ? (string) $monitorParam->id
                : (string) $monitorParam;

            return Limit::perMinute(10)
                ->by("check-now:{$monitorId}|{$request->ip()}")
                ->response(static fn (Request $req, array $headers) => response()->json([
                    'message' => 'Too many manual check requests. Please wait a moment and try again.',
                ], 429, $headers));
        });

        RateLimiter::for('notification-test', function (Request $request): Limit {
            return Limit::perMinute(5)
                ->by("notification-test:{$request->ip()}")
                ->response(static fn (Request $req, array $headers) => response()->json([
                    'message' => 'Too many test notification requests. Please wait a minute before trying again.',
                ], 429, $headers));
        });

        RateLimiter::for('public-status', function (Request $request): Limit {
            $perMinute = max(10, (int) config('status_pages.public_rate_limit_per_minute', 60));

            return Limit::perMinute($perMinute)
                ->by("public-status:{$request->ip()}")
                ->response(static fn (Request $req, array $headers) => response()->json([
                    'message' => 'Too many status requests. Please slow down and try again shortly.',
                ], 429, $headers));
        });

        RateLimiter::for('heartbeat-ping', function (Request $request): array {
            $ip = (string) $request->ip();
            $tokenHash = hash('sha256', (string) $request->route('token', ''));

            $tooManyResponse = static fn (Request $req, array $headers) => response()->json([
                'message' => 'Too many heartbeat requests. Please slow down.',
            ], 429, $headers);

            return [
                Limit::perMinute(60)
                    ->by("hb-token:{$tokenHash}")
                    ->response($tooManyResponse),
                Limit::perMinute(120)
                    ->by("hb-ip:{$ip}")
                    ->response($tooManyResponse),
            ];
        });

        RateLimiter::for('mfa-verify', function (Request $request): array {
            $ip = (string) $request->ip();
            $challengeHash = hash('sha256', (string) $request->input('challenge_token', ''));

            $tooManyResponse = static fn (Request $req, array $headers) => response()->json([
                'message' => 'Too many MFA verification attempts. Please wait a minute and try again.',
            ], 429, $headers);

            return [
                Limit::perMinute(6)
                    ->by("mfa-challenge:{$challengeHash}|{$ip}")
                    ->response($tooManyResponse),
                Limit::perMinute(20)
                    ->by("mfa-ip:{$ip}")
                    ->response($tooManyResponse),
            ];
        });
    }
}
