<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            \App\Http\Middleware\CorsMiddleware::class,
        ]);

        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminMiddleware::class,
            'auth.simple' => \App\Http\Middleware\SimpleAuthMiddleware::class,
            'cors' => \App\Http\Middleware\CorsMiddleware::class,
            'query.log' => \App\Http\Middleware\QueryLogMiddleware::class,
        ]);

        // Uncomment the line below to enable query logging for all API routes
        // $middleware->api(prepend: [\App\Http\Middleware\QueryLogMiddleware::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
