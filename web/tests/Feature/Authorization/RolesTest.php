<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Authorization\AssignRoles;
use App\Authorization\Permission;
use App\Authorization\Role;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** Tenant-scoped roles, permission checks and audited changes (ADR-0038). */
final class RolesTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private Tenant $alpha;

    private Tenant $beta;

    private TenantContext $tenants;

    private AssignRoles $assign;

    protected function setUp(): void
    {
        parent::setUp();

        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $this->beta = $provision('beta', 'Beta Contact Centre', 'beta.alotempo.test');
        $this->tenants = $this->app->make(TenantContext::class);
        $this->assign = $this->app->make(AssignRoles::class);
    }

    public function test_every_role_maps_to_known_permissions_and_owner_holds_all(): void
    {
        $this->assertSame(Permission::cases(), Role::Owner->permissions());
        foreach (Role::cases() as $role) {
            $this->assertNotSame([], $role->permissions(), "{$role->value} grants nothing");
        }
        $this->assertNotContains(Permission::OwnersAssign, Role::Admin->permissions());
        $this->assertSame([Permission::CallsHandle], Role::Agent->permissions());
    }

    public function test_permissions_are_the_union_of_roles_and_drive_the_gates(): void
    {
        $this->tenants->run($this->alpha->id, function (): void {
            $user = User::factory()->create();
            $this->assign->sync($user, [Role::Agent, Role::QualityAnalyst], null);

            $fresh = User::query()->findOrFail($user->id);
            $this->assertTrue($fresh->hasPermission(Permission::CallsHandle));
            $this->assertTrue($fresh->hasPermission(Permission::QualityReview));
            $this->assertFalse($fresh->hasPermission(Permission::UsersManage));
            $this->assertTrue(Gate::forUser($fresh)->allows(Permission::RecordingsListen->value));
            $this->assertTrue(Gate::forUser($fresh)->denies(Permission::BillingView->value));
        });
    }

    public function test_a_users_permissions_grant_nothing_while_another_tenant_is_bound(): void
    {
        $owner = $this->tenants->run($this->alpha->id, function (): User {
            $user = User::factory()->create();
            $this->assign->sync($user, [Role::Owner], null);
            $this->assertTrue($user->hasPermission(Permission::UsersManage));

            return $user;
        });

        // Regression: the permission cache filled under Alpha must not
        // authorise anything while Beta is the bound tenant.
        $this->tenants->run($this->beta->id, function () use ($owner): void {
            foreach (Permission::cases() as $permission) {
                $this->assertTrue(Gate::forUser($owner)->denies($permission->value), $permission->value);
            }
        });
    }

    public function test_role_changes_are_audited(): void
    {
        $this->tenants->run($this->alpha->id, function (): void {
            $owner = User::factory()->create();
            $this->assign->sync($owner, [Role::Owner], null);
            $agent = User::factory()->create();
            $this->assign->sync($agent, [Role::Agent], $owner);
            $this->assign->sync($agent, [Role::Supervisor], $owner);

            $event = AuditEvent::query()->where('action', 'rbac.roles.changed')->where('target_id', $agent->id)->orderByDesc('sequence')->firstOrFail();
            $this->assertSame(['added' => ['supervisor'], 'removed' => ['agent']], $event->context);
        });
    }

    public function test_only_owners_manage_the_owner_role_and_one_owner_always_remains(): void
    {
        $this->tenants->run($this->alpha->id, function (): void {
            $owner = User::factory()->create();
            $this->assign->sync($owner, [Role::Owner], null);
            $admin = User::factory()->create();
            $this->assign->sync($admin, [Role::Admin], $owner);
            $agent = User::factory()->create();

            $this->assertRefused(fn () => $this->assign->sync($agent, [Role::Owner], $admin), 'Only an owner');
            $this->assertRefused(fn () => $this->assign->sync($owner, [Role::Admin], $owner), 'Another owner');
            $this->assertRefused(fn () => $this->assign->sync($owner, [], null), 'at least one owner');
            $this->assertRefused(fn () => $this->assign->sync($agent, [Role::Agent], User::query()->findOrFail($agent->id)), 'may not change roles');

            $second = User::factory()->create();
            $this->assign->sync($second, [Role::Owner], $owner);
            $this->assign->sync($owner, [Role::Admin], $second);
            $this->assertSame([Role::Admin], User::query()->findOrFail($owner->id)->roles());
        });
    }

    public function test_assignments_are_isolated_and_cannot_point_at_another_tenants_user(): void
    {
        $betaUser = $this->tenants->run($this->beta->id, fn (): User => User::factory()->create());
        $this->tenants->run($this->beta->id, fn () => $this->assign->sync($betaUser, [Role::Agent], null));

        $this->tenants->run($this->alpha->id, function () use ($betaUser): void {
            $this->assertSame(0, DB::scalar('SELECT count(*) FROM role_assignments'));

            $this->expectException(QueryException::class);
            DB::insert("INSERT INTO role_assignments (id, user_id, role) VALUES (gen_random_uuid(), ?, 'owner')", [$betaUser->id]);
        });
    }

    /** @param  \Closure(): void  $change */
    private function assertRefused(\Closure $change, string $message): void
    {
        try {
            DB::transaction($change);
            $this->fail('The role change was allowed.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, implode(' ', $e->errors()['roles'] ?? []));
        }
    }
}
