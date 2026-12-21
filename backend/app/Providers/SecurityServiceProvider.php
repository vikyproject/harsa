<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class SecurityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Pengguna yang sudah masuk dihitung per akun, tamu per alamat IP
        RateLimiter::for('harsa-api', function (Request $request) {
            if ($user = $request->user()) {
                $limit = (int) config('security.api_rate_limit');

                return $limit > 0 ? Limit::perMinute($limit)->by('user:'.$user->getAuthIdentifier()) : Limit::none();
            }

            $limit = (int) config('security.guest_rate_limit');

            return $limit > 0 ? Limit::perMinute($limit)->by('ip:'.$request->ip()) : Limit::none();
        });
    }
}