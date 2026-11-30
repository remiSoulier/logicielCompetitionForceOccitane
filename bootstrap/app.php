<?php

use App\Http\Middleware\EnsureCompetitionOpened;
use App\Http\Middleware\EnsureCompetitionOwnership;
use App\Http\Middleware\EnsureRegieAccess;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'competition.ouverte' => EnsureCompetitionOpened::class,
            'competition.proprietaire' => EnsureCompetitionOwnership::class,
            'acces.regie' => EnsureRegieAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
