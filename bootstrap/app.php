<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // A company's user only opens the modules User Master gave them
        $middleware->web(append: [\App\Http\Middleware\CheckModuleAccess::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
