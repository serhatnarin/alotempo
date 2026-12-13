<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\PlatformConsole;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')->group(base_path('routes/platform.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First, so every log line and audit event of the request carries it.
        $middleware->prepend(AssignRequestId::class);

        // Identity Center posts the SAML answer cross-site; the response is
        // bound to its request by the signed assertion and the request-id
        // cookie instead (ADR-0048).
        $middleware->validateCsrfTokens(except: ['saml/acs']);

        // The tenant must be bound before anything loads the signed-in user,
        // resolves route models or checks permissions, because tenant rows
        // are only visible inside their tenant; the locale depends on both.
        // The priority list names the AuthenticatesRequests contract, so the
        // anchor must be that contract: each prepend lands directly before
        // it, giving IdentifyTenant, SetLocale, Authenticate, ...,
        // SubstituteBindings, Authorize.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: IdentifyTenant::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: SetLocale::class);
        // The console picks the staff guard before the locale reads the user.
        $middleware->prependToPriorityList(before: SetLocale::class, prepend: PlatformConsole::class);

        // Guests on the console go to Identity Center, not the tenant sign-in.
        $middleware->redirectGuestsTo(fn (Request $request): string => $request->routeIs('console.*') ? route('console.login') : route('login'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
