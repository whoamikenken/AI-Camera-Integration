<?php

use App\Http\Middleware\CheckPermission;
use App\Http\Responses\ApiResponse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        $csrfExcept = [
            'api/*',
            'Subscribe/*',
            'crane/*',
        ];

        if (in_array($_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? 'production', ['local', 'testing'], true)) {
            $csrfExcept[] = 'action/*';
        }

        $middleware->validateCsrfTokens(except: $csrfExcept);

        $middleware->alias([
            'permission' => CheckPermission::class,
            'active' => \App\Http\Middleware\EnsureUserIsActive::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => null);

        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $renderDatabaseError = function (\Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $correlationId = (string) Str::uuid();

            Log::error('Database error on API request', [
                'correlation_id' => $correlationId,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
                'code' => $e->getCode(),
                'path' => $request->path(),
                'method' => $request->method(),
            ]);

            return ApiResponse::error(
                'Service temporarily unavailable',
                503,
                null,
                ['correlation_id' => $correlationId]
            )->header('X-Correlation-Id', $correlationId);
        };

        $exceptions->render(function (QueryException $e, Request $request) use ($renderDatabaseError) {
            return $renderDatabaseError($e, $request);
        });

        $exceptions->render(function (\PDOException $e, Request $request) use ($renderDatabaseError) {
            return $renderDatabaseError($e, $request);
        });
    })->create();
