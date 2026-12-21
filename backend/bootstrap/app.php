<?php

use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'active' => EnsureUserIsActive::class,
        ]);
                // Header keamanan untuk semua tanggapan, termasuk 401, 404, dan galat
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
                // Di belakang proxy HTTPS: percayai header X-Forwarded-* agar alamat IP dan HTTPS terbaca benar.
        // TRUSTED_PROXIES=* (aman bila hanya proxy yang bisa menjangkau PHP) atau daftar alamat dipisah koma.
        if (filled(env('TRUSTED_PROXIES'))) {
            $middleware->trustProxies(at: env('TRUSTED_PROXIES') === '*' ? '*' : array_map('trim', explode(',', (string) env('TRUSTED_PROXIES'))));
        }
        // Pembatas laju untuk semua rute API
        $middleware->api(append: ['throttle:harsa-api']);
        $middleware->redirectGuestsTo(fn (Request $request) => null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Semua galat di bawah /api dikembalikan sebagai JSON
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request, Throwable $e) => $request->is('api/*') || $request->expectsJson()
        );
    })->create();