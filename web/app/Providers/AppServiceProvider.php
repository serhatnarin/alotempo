<?php

declare(strict_types=1);

namespace App\Providers;

use App\Authorization\Permission;
use App\Database\IamPostgresConnector;
use App\Listeners\RecordAuthenticationEvents;
use App\Models\User;
use App\Telephony\SipCredentials;
use App\Tenancy\TenantContext;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Scoped: one tenant binding per request or job, reset between them
        // by the container even under long-lived workers.
        $this->app->scoped(TenantContext::class, fn ($app): TenantContext => new TenantContext(
            $app->make(DatabaseManager::class)->connection(),
        ));

        // Every pgsql connection goes through the connector that can sign
        // in with an IAM token (ADR-0036).
        $this->app->bind('db.connector.pgsql', IamPostgresConnector::class);

        $this->app->singleton(SipCredentials::class, fn ($app): SipCredentials => new SipCredentials(
            secret: self::optionalString($app['config']->get('telephony.sip.secret')),
            domain: self::optionalString($app['config']->get('telephony.sip.domain')),
            websocketUrl: self::optionalString($app['config']->get('telephony.sip.websocket_url')),
            lifetimeSeconds: (int) $app['config']->get('telephony.sip.lifetime_seconds'),
        ));
    }

    private static function optionalString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    public function boot(): void
    {
        Event::subscribe(RecordAuthenticationEvents::class);

        // Every check names a permission; roles only group permissions. A
        // user is granted nothing outside their own tenant, even when a
        // user object (and its cached permissions) outlives the request
        // that loaded it.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->tenant_id === $this->app->make(TenantContext::class)->id()
                && $user->hasPermission($permission));
        }
    }
}
