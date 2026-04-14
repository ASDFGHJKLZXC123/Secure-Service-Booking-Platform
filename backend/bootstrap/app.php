<?php

use App\Http\Middleware\AttachRequestContext;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\EnsureUserRole;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('notifications:send-reminders')->everyFifteenMinutes();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(AttachRequestContext::class);
        $middleware->alias([
            'role' => EnsureUserRole::class,
            'account.active' => EnsureAccountActive::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (\Throwable $throwable): void {
            $request = request();
            Log::error('Unhandled exception', [
                'request_id' => $request->attributes->get('request_id'),
                'user_id' => $request->user()?->id,
                'path' => $request->path(),
                'method' => $request->method(),
                'exception' => $throwable::class,
                'message' => $throwable->getMessage(),
            ]);
        });
    })->create();
