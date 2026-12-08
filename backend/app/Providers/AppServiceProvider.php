<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Calls arrive from Vercel's servers, so the socket IP is shared. The frontend forwards the
        // rider's IP with a shared secret; only then is it trusted for a per-client bucket.
        RateLimiter::for('auth', function (Request $request) {
            $identity = $request->input('login', $request->input('email', ''));
            $identity = is_string($identity) ? Str::lower($identity) : '';
            $clientIp = $this->trustedClientIp($request);

            return [
                Limit::perMinute(10)->by('identity:'.$identity),
                $clientIp !== null
                    ? Limit::perMinute(30)->by('auth-ip:'.$clientIp)
                    : Limit::perMinute(120)->by('auth-global'),
            ];
        });

        // Password checks on a signed-in account (change password, delete account), per rider.
        RateLimiter::for('account', fn (Request $request) => Limit::perMinute(6)->by('account:'.$request->user()?->id));
    }

    private function trustedClientIp(Request $request): ?string
    {
        $secret = (string) config('services.internal.secret');
        $given = (string) $request->header('X-Internal-Key');

        if ($secret === '' || ! hash_equals($secret, $given)) {
            return null;
        }

        $ip = $request->header('X-Client-IP');

        return is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
    }
}
