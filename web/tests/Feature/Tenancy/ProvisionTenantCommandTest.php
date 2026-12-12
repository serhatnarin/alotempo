<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

final class ProvisionTenantCommandTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    public function test_it_creates_a_tenant_reachable_by_its_host(): void
    {
        $exitCode = Artisan::call('tenant:provision', ['slug' => 'omnipulse', 'name' => 'Omnipulse', 'host' => 'Omnipulse.alotempo.test', '--locale' => 'tr']);
        $this->assertSame(Command::SUCCESS, $exitCode);

        $tenants = $this->app->make(TenantContext::class);
        $tenantId = $tenants->resolveHost('omnipulse.alotempo.test');
        $this->assertNotNull($tenantId);

        $tenants->bind($tenantId);
        $this->assertSame('tr', DB::table('tenants')->value('default_locale'));
        $this->assertSame('omnipulse.alotempo.test', DB::table('tenant_domains')->value('host'));
    }

    public function test_it_rejects_invalid_input_without_writing(): void
    {
        $exitCode = Artisan::call('tenant:provision', ['slug' => 'Bad Slug', 'name' => 'X', 'host' => 'not a host', '--locale' => 'de']);
        $this->assertSame(Command::INVALID, $exitCode);

        $this->assertNull($this->app->make(TenantContext::class)->resolveHost('not a host'));
    }
}
