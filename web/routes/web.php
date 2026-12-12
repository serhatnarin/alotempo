<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\RequireTwoFactorAuthentication;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*
 * Tenant application. Every route is bound to the tenant that owns the
 * hostname; sign-in routes come from Fortify with the same middleware
 * (config/fortify.php).
 */
Route::middleware([IdentifyTenant::class, SetLocale::class, HandleInertiaRequests::class])->group(function (): void {
    Route::redirect('/', '/dashboard');

    Route::middleware('auth')->group(function (): void {
        Route::get('/security/two-factor', fn () => Inertia::render('security/two-factor'))
            ->name('security.two-factor');

        Route::middleware(RequireTwoFactorAuthentication::class)->group(function (): void {
            Route::get('/dashboard', fn () => Inertia::render('dashboard'))->name('dashboard');
        });
    });
});
