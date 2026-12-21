<?php

use App\Http\Middleware\ApplyMailSettings;
use App\Http\Middleware\ExpireIdleSanctumTokens;
use App\Http\Middleware\ExpireIdleWebSession;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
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
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            ApplyMailSettings::class,
            ExpireIdleWebSession::class,
        ]);

        $middleware->prependToPriorityList(AuthenticatesRequests::class, ExpireIdleSanctumTokens::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
