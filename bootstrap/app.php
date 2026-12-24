<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->throttleApi();
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\PlainQueryValues::class);

        // Behind a proxy or load balancer: set TRUSTED_PROXIES to its address, otherwise HTTPS is not recognised.
        // Read from the real environment because the configuration is not loaded yet at this point.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : explode(',', $proxies));
        }

        // Configure CSRF exclusions
        $middleware->validateCsrfTokens(except: [
            'midtrans/*',
            'api/midtrans/notification',
        ]);
        
        // Register middleware alias
        $middleware->alias([
            'admin.access' => \App\Http\Middleware\AdminAccess::class,
            'midtrans.signature' => \App\Http\Middleware\VerifyMidtransSignature::class,
            'role.protect' => \App\Http\Middleware\RoleProtection::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // The pages call these endpoints with fetch(): errors must come back as JSON, not a redirect
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->expectsJson()
            || $request->isJson() || $request->is('api/*', 'cart', 'cart/*'));
    })->create();