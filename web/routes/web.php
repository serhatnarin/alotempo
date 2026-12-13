<?php

declare(strict_types=1);

use App\Authorization\Permission;
use App\Http\Controllers\Auth\InvitationController;
use App\Http\Controllers\Settings\CallingController;
use App\Http\Controllers\Settings\CallQueuesController;
use App\Http\Controllers\Settings\DialPrefixesController;
use App\Http\Controllers\Settings\InvitationsController;
use App\Http\Controllers\Settings\PhoneNumbersController;
use App\Http\Controllers\Settings\UserRolesController;
use App\Http\Controllers\Settings\UsersController;
use App\Http\Controllers\Telephony\AgentStatusController;
use App\Http\Controllers\Telephony\CallNotesController;
use App\Http\Controllers\Telephony\CallsController;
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

            Route::middleware(['can:'.Permission::RoutingManage->value])->group(function (): void {
                Route::get('/settings/calling', [CallingController::class, 'index'])->name('settings.calling');
                Route::middleware('throttle:60,1')->group(function (): void {
                    Route::post('/settings/queues', [CallQueuesController::class, 'store'])->name('settings.queues.store');
                    Route::put('/settings/queues/{queue}', [CallQueuesController::class, 'update'])->name('settings.queues.update');
                    Route::delete('/settings/queues/{queue}', [CallQueuesController::class, 'destroy'])->name('settings.queues.destroy');
                    Route::put('/settings/queues/{queue}/members', [CallQueuesController::class, 'members'])->name('settings.queues.members');
                    Route::put('/settings/numbers/{number}', [PhoneNumbersController::class, 'update'])->name('settings.numbers.update');
                    Route::post('/settings/dial-prefixes', [DialPrefixesController::class, 'store'])->name('settings.dial-prefixes.store');
                    Route::delete('/settings/dial-prefixes/{prefix}', [DialPrefixesController::class, 'destroy'])->name('settings.dial-prefixes.destroy');
                });
            });

            // Authorised in the controller: any of calls.monitor, reports.view or calls.handle.
            Route::get('/calls', [CallsController::class, 'index'])->name('calls');

            Route::get('/desk', [DeskController::class, 'show'])
                ->middleware('can:'.Permission::CallsHandle->value)->name('desk');
            Route::post('/telephony/sip-credentials', [SipCredentialsController::class, 'store'])
                ->middleware(['can:'.Permission::CallsHandle->value, 'throttle:30,1'])->name('telephony.sip-credentials');
            Route::get('/telephony/last-call', [CallNotesController::class, 'last'])
                ->middleware(['can:'.Permission::CallsHandle->value, 'throttle:60,1'])->name('telephony.last-call');
            Route::put('/calls/{call}/note', [CallNotesController::class, 'update'])
                ->whereUuid('call')
                ->middleware(['can:'.Permission::CallsHandle->value, 'throttle:60,1'])->name('calls.note');
            Route::put('/telephony/agent-status', [AgentStatusController::class, 'update'])
                ->middleware(['can:'.Permission::CallsHandle->value, 'throttle:60,1'])->name('telephony.agent-status');
        });
    });
});
