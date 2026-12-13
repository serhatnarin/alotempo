<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Audit\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\PasswordUpdatedViaController;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Writes sign-in and account-security events to the tenant's audit log
 * (rulebook 03: logins, MFA changes). Identifiers only: never e-mail
 * addresses typed into a failed sign-in, passwords or codes.
 */
final readonly class RecordAuthenticationEvents
{
    public function __construct(private AuditLog $audit) {}

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'login',
            Logout::class => 'logout',
            Failed::class => 'failed',
            Lockout::class => 'lockout',
            PasswordReset::class => 'passwordReset',
            PasswordUpdatedViaController::class => 'passwordUpdated',
            TwoFactorAuthenticationEnabled::class => 'twoFactorEnabled',
            TwoFactorAuthenticationConfirmed::class => 'twoFactorConfirmed',
            TwoFactorAuthenticationDisabled::class => 'twoFactorDisabled',
            TwoFactorAuthenticationFailed::class => 'twoFactorFailed',
            RecoveryCodesGenerated::class => 'recoveryCodesGenerated',
            RecoveryCodeReplaced::class => 'recoveryCodeUsed',
        ];
    }

    public function login(Login $event): void
    {
        if (! $this->isTenantGuard($event->guard)) {
            return;
        }
        $this->forUser('auth.sign_in.succeeded', $event->user, ['remember' => $event->remember]);
    }

    public function logout(Logout $event): void
    {
        if (! $this->isTenantGuard($event->guard)) {
            return;
        }
        $this->forUser('auth.sign_out', $event->user);
    }

    public function failed(Failed $event): void
    {
        if (! $this->isTenantGuard($event->guard)) {
            return;
        }
        // An unknown address leaves no identifier: the log must not collect
        // whatever someone typed into the form.
        $this->forUser('auth.sign_in.failed', $event->user, actorIsUser: false);
    }

    public function lockout(Lockout $event): void
    {
        $this->audit->record('auth.sign_in.locked_out');
    }

    public function passwordReset(PasswordReset $event): void
    {
        $this->forUser('auth.password.reset', $event->user);
    }

    public function passwordUpdated(PasswordUpdatedViaController $event): void
    {
        $this->forUser('auth.password.changed', $event->user);
    }

    public function twoFactorEnabled(TwoFactorAuthenticationEnabled $event): void
    {
        $this->forUser('auth.two_factor.enabled', $event->user);
    }

    public function twoFactorConfirmed(TwoFactorAuthenticationConfirmed $event): void
    {
        $this->forUser('auth.two_factor.confirmed', $event->user);
    }

    public function twoFactorDisabled(TwoFactorAuthenticationDisabled $event): void
    {
        $this->forUser('auth.two_factor.disabled', $event->user);
    }

    public function twoFactorFailed(TwoFactorAuthenticationFailed $event): void
    {
        $this->forUser('auth.two_factor.failed', $event->user, actorIsUser: false);
    }

    public function recoveryCodesGenerated(RecoveryCodesGenerated $event): void
    {
        $this->forUser('auth.recovery_codes.generated', $event->user);
    }

    public function recoveryCodeUsed(RecoveryCodeReplaced $event): void
    {
        $this->forUser('auth.recovery_code.used', $event->user);
    }

    /**
     * Platform staff sign in on their own guard and are audited in the
     * platform log (ADR-0048); only tenant users belong in a tenant's log.
     */
    private function isTenantGuard(string $guard): bool
    {
        return $guard === 'web';
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function forUser(string $action, mixed $user, array $context = [], bool $actorIsUser = true): void
    {
        if (! $user instanceof User) {
            $this->audit->record($action, context: $context);

            return;
        }

        $this->audit->record(
            $action,
            target: $user,
            context: $context,
            actorId: $actorIsUser ? $user->id : null,
        );
    }
}
