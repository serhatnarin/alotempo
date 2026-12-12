<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Http\Middleware\IdentifyTenant;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

final class IdentifyTenantTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    protected function setUp(): void
    {
        parent::setUp();

        Route::middleware(IdentifyTenant::class)->get('/__tenant-probe', fn () => [
            'tenant' => app(TenantContext::class)->id(),
            'visible_tenants' => DB::table('tenants')->count(),
        ]);
    }

    public function test_a_request_is_bound_to_the_tenant_that_owns_its_host(): void
    {
        $tenant = $this->app->make(ProvisionTenant::class)('alpha', 'Alpha', 'alpha.alotempo.test');
        $this->app->make(TenantContext::class)->forget();

        $this->get('http://alpha.alotempo.test/__tenant-probe')
            ->assertOk()
            ->assertExactJson(['tenant' => $tenant->id, 'visible_tenants' => 1]);
    }

    public function test_an_unknown_host_gets_not_found(): void
    {
        $this->get('http://nobody.alotempo.test/__tenant-probe')->assertNotFound();
    }
}
