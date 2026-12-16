<?php

use App\Http\Middleware\AuthenticateDevice;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireFeature;
use App\Http\Middleware\ResolveCurrentShop;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);
        // Gateways post back cross-site; those requests are verified with the gateway instead.
        $middleware->validateCsrfTokens(except: ['payments/sslcommerz/*', 'channels/*']);

        $middleware->append(SecurityHeaders::class);

        // Changing the password signs every other device out.
        $middleware->authenticateSessions();

        $middleware->web(append: [
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'feature' => RequireFeature::class,
            'admin' => EnsureSuperAdmin::class,
        ]);

        // Resolve the current shop / device before route-model binding, so bound models
        // are already scoped to that shop (BelongsToShop) and other shops' rows 404.
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: ResolveCurrentShop::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: AuthenticateDevice::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
