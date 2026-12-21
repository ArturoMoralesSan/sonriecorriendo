<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SyncRaceStatuses;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))

    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )

    ->withMiddleware(function (Middleware $middleware): void {

        /*
        |--------------------------------------------------------------------------
        | Middleware aliases
        |--------------------------------------------------------------------------
        */

        $middleware->alias([
            'permission' => PermissionMiddleware::class,
            'role' => RoleMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Cookies
        |--------------------------------------------------------------------------
        */

        $middleware->encryptCookies(
            except: [
                'appearance',
                'sidebar_state',
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Web middleware
        |--------------------------------------------------------------------------
        */

        $middleware->web(append: [
            SyncRaceStatuses::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | CSRF exceptions
        |--------------------------------------------------------------------------
        |
        | Mercado Pago enviará Webhooks directamente a esta ruta.
        | Como Mercado Pago no tiene el token CSRF de Laravel,
        | esta ruta debe quedar fuera de la validación CSRF.
        |
        */

        $middleware->validateCsrfTokens(except: [
            'mercadopago/webhook',
            // Contador de tráfico: solo registra visitas anónimas.
            'visita',
            'visita/duracion',
        ]);
    })

    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*')
                || $request->expectsJson(),
        );
    })

    ->create();
