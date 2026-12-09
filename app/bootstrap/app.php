<?php

use App\Http\Middleware\AktualisierungAusstehend;
use App\Http\Middleware\GesperrteAbmelden;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\KeinReferer;
use App\Http\Middleware\RevisionBeschraenken;
use App\Http\Middleware\VertrauenswuerdigeProxies;
use App\Http\Middleware\ZurInstallation;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Setup must run before the sessions table exists, so it stays outside the web group.
        then: function () {
            Route::group([], __DIR__.'/../routes/setup.php');
            Route::group([], __DIR__.'/../routes/betrieb.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->replace(TrustProxies::class, VertrauenswuerdigeProxies::class);
        $middleware->prepend(ZurInstallation::class);

        $middleware->alias(['kein-referer' => KeinReferer::class]);

        $middleware->web(append: [
            AktualisierungAusstehend::class,
            GesperrteAbmelden::class,
            RevisionBeschraenken::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
