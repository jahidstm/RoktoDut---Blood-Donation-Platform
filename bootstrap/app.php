<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        channels: __DIR__ . '/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureUserHasRole::class,
            'org.verified' => \App\Http\Middleware\EnsureOrganizationVerified::class,
            'internal.secret' => \App\Http\Middleware\VerifyInternalSecret::class,
        ]);

        // Which proxies to trust comes from TRUSTED_PROXIES (see AppServiceProvider). None by default,
        // so a client cannot choose its own IP address with X-Forwarded-For.
        $middleware->web(append: [\App\Http\Middleware\SecurityHeaders::class]);

        // 🤖 Telegram webhook CSRF থেকে বাদ রাখা (Telegram server থেকে POST আসে)
        $middleware->validateCsrfTokens(except: [
            'telegram/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->reportable(function (\Throwable $e) {
            if (app()->environment('production') || app()->environment('local')) {
                // Ignore 404, 403 etc.
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $e->getStatusCode() < 500) {
                    return;
                }

                try {
                    $telegram = app(\App\Services\TelegramService::class);
                    $message = "🚨 <b>System Error!</b>\n\n"
                        . "<b>Message:</b> " . e(\Illuminate\Support\Str::limit($e->getMessage(), 100)) . "\n"
                        . "<b>File:</b> " . e($e->getFile()) . ":" . $e->getLine() . "\n"
                        . "<b>URL:</b> " . e(request()->url()) . "\n"
                        . "<b>User ID:</b> " . (auth()->id() ?? 'Guest');

                    $telegram->sendAdminAlert($message);
                } catch (\Throwable $err) {
                    // Fail silently to prevent loops
                }
            }
        });
    })->create();
