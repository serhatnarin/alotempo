<?php

declare(strict_types=1);

use App\Http\Controllers\Platform\SamlController;
use App\Http\Controllers\Platform\TenantsController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\PlatformConsole;
use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\Route;

/*
 * Platform administration console (ADR-0048). Every route answers only on
 * the console host (PlatformConsole, 404 elsewhere) and signs staff in
 * through IAM Identity Center; there is no password sign-in here.
 */
Route::middleware([PlatformConsole::class, SetLocale::class, HandleInertiaRequests::class])->group(function (): void {
    Route::get('/saml/metadata', [SamlController::class, 'metadata'])->name('console.saml.metadata');
    Route::get('/saml/login', [SamlController::class, 'login'])->middleware('throttle:20,1')->name('console.login');
    Route::post('/saml/acs', [SamlController::class, 'acs'])->middleware('throttle:20,1')->name('console.saml.acs');
    Route::get('/console/signed-out', [SamlController::class, 'signedOut'])->name('console.signed-out');

    Route::middleware('auth:staff')->group(function (): void {
        Route::redirect('/console', '/console/tenants');
        Route::get('/console/tenants', [TenantsController::class, 'index'])->name('console.tenants');
        Route::post('/console/tenants', [TenantsController::class, 'store'])
            ->middleware('throttle:30,1')->name('console.tenants.store');
        Route::post('/console/tenants/{tenant}/owner-invitations', [TenantsController::class, 'inviteOwner'])
            ->middleware('throttle:30,1')->name('console.tenants.invite-owner');
        Route::post('/console/sign-out', [SamlController::class, 'logout'])->name('console.sign-out');
    });
});
