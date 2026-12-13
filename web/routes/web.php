<?php

declare(strict_types=1);

use App\Authorization\Permission;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Settings\InvitationsController;
use App\Http\Controllers\Settings\UserRolesController;
use App\Http\Controllers\Settings\UsersController;
use App\Http\Controllers\Telephony\AgentStatusController;
use App\Http\Controllers\Telephony\DeskController;
use App\Http\Controllers\Telephony\SipCredentialsController;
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

    Route::middleware('guest')->group(function (): void {
        Route::get('/invitations/{token}', [InvitationController::class, 'show'])->name('invitations.show');
        Route::post('/invitations/{token}', [InvitationController::class, 'store'])
            ->middleware('throttle:10,1')->name('invitations.accept');
    });

    Route::middleware('auth')->group(function (): void {
        Route::get('/security/two-factor', fn () => Inertia::render('security/two-factor'))
            ->name('security.two-factor');

        Route::middleware(RequireTwoFactorAuthentication::class)->group(function (): void {
            Route::get('/dashboard', fn () => Inertia::render('dashboard'))->name('dashboard');

            Route::get('/settings/users', [UsersController::class, 'index'])
                ->middleware('can:'.Permission::UsersView->value)->name('settings.users');
            Route::post('/settings/invitations', [InvitationsController::class, 'store'])
                ->middleware(['can:'.Permission::UsersManage->value, 'throttle:30,1'])->name('settings.invitations.store');
            Route::delete('/settings/invitations/{invitation}', [InvitationsController::class, 'destroy'])
                ->middleware('can:'.Permission::UsersManage->value)->name('settings.invitations.destroy');
            Route::put('/settings/users/{user}/roles', [UserRolesController::class, 'update'])
                ->middleware('can:'.Permission::RolesAssign->value)->name('settings.users.roles');

            Route::get('/desk', [DeskController::class, 'show'])
                ->middleware('can:'.Permission::CallsHandle->value)->name('desk');
            Route::post('/telephony/sip-credentials', [SipCredentialsController::class, 'store'])
                ->middleware(['can:'.Permission::CallsHandle->value, 'throttle:30,1'])->name('telephony.sip-credentials');
            Route::put('/telephony/agent-status', [AgentStatusController::class, 'update'])
                ->middleware(['can:'.Permission::CallsHandle->value, 'throttle:60,1'])->name('telephony.agent-status');
        });
    });
});
