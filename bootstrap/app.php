<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\NoStore;
use App\Http\Middleware\VerifyCronSecret;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('cron.secret')->group(base_path('routes/cron.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo('/dashboard');
        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'cron.secret' => VerifyCronSecret::class,
            'no-store' => NoStore::class,
        ]);
        $middleware->trustProxies(at: '*');
    })
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth']])
    ->withExceptions(function (Exceptions $exceptions) {
        // One-line log entry instead of the full stack trace
        $exceptions->report(function (Throwable $e) {
            error_log(get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
        })->stop(); // stop = skip the default (stack trace) logging
    })
    ->create();
