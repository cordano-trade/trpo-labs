<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        // Маршруты ЛР №3 и №4 используют общий префикс /api.
        api: [__DIR__.'/../routes/api.php', __DIR__.'/../routes/links.php'],
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        if (env('LAB_DEMO')) {
            $middleware->prepend(\App\Http\Middleware\DemoAccess::class);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
