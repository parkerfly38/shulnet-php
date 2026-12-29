<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::bind('email', function ($value) {
                return \App\Models\CampaignEmail::findOrFail($value);
            });
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'locale']);

        $middleware->validateCsrfTokens(except: [
            'api/*',
            // Mail apps' one-click unsubscribe posts here without a session; the encrypted token is the proof.
            'fundraising/unsubscribe/*',
            'campaigns/unsubscribe/*',
            'service-schedule/unsubscribe/*',
            // Payment processors post here; the request signature is the proof.
            'webhooks/*',
        ]);

        $middleware->web(append: [
            HandleAppearance::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->api(prepend: [
            \Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful::class,
        ]);

        // Register role-based middleware
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'require-all-roles' => \App\Http\Middleware\RequireAllRolesMiddleware::class,
            'permission' => \App\Http\Middleware\PermissionMiddleware::class,
            'audit' => \App\Http\Middleware\AuditAccess::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A failed form keeps its input in the session, which can be a database table. Never these.
        $exceptions->dontFlash(['card_number', 'cvv', 'expiration_date', 'account_number', 'routing_number']);
    })->create();
