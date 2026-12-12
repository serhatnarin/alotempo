<?php

declare(strict_types=1);

namespace App\Providers;

use App\Tenancy\TenantContext;
use Illuminate\Database\DatabaseManager;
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
    }

    public function boot(): void {}
}
