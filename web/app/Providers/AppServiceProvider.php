<?php

declare(strict_types=1);

namespace App\Providers;

use App\Authorization\Permission;
use App\Database\IamPostgresConnector;
use App\Listeners\RecordAuthenticationEvents;
use App\Models\User;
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
    }

    public function boot(): void
    {
        Event::subscribe(RecordAuthenticationEvents::class);

        // Every check names a permission; roles only group permissions.
        foreach (Permission::cases() as $permission) {
            Gate::define($permission->value, fn (User $user): bool => $user->hasPermission($permission));
        }
    }
}
