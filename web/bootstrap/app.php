<?php

declare(strict_types=1);

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // First, so every log line and audit event of the request carries it.
        $middleware->prepend(AssignRequestId::class);

        // The tenant must be bound before anything loads the signed-in user,
        // resolves route models or checks permissions, because tenant rows
        // are only visible inside their tenant; the locale depends on both.
        // The priority list names the AuthenticatesRequests contract, so the
        // anchor must be that contract: each prepend lands directly before
        // it, giving IdentifyTenant, SetLocale, Authenticate, ...,
        // SubstituteBindings, Authorize.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: IdentifyTenant::class);
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: SetLocale::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
