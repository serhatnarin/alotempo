<?php

declare(strict_types=1);

namespace Tests\Feature\Telephony;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Models\AuditEvent;
use App\Models\CallQueue;
use App\Models\OutboundDialPrefix;
use App\Models\PhoneNumber;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** Calling settings for tenant administrators (ADR-0042). */
final class CallingSettingsTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private const string BETA = 'http://beta.alotempo.test';

    private Tenant $alpha;

    private Tenant $beta;

    private TenantContext $tenants;

    protected function setUp(): void
    {
        parent::setUp();
        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $this->beta = $provision('beta', 'Beta Çağrı Merkezi', 'beta.alotempo.test', 'tr');
        $this->tenants = $this->app->make(TenantContext::class);
    }

    public function test_an_admin_sees_queues_agents_numbers_and_destinations_without_carrier_routing(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $agent = $this->member($this->alpha, Role::Agent, 'Ayşe');
        $this->member($this->alpha, Role::Billing, 'Bora');
        $queue = $this->queue($this->alpha, 'Sales');
        $this->tenants->run($this->alpha->id, fn () => $queue->members()->attach($agent->id));
        $number = $this->number($this->alpha, '+902120000001', $queue);
        $this->prefix($this->alpha, '+90');
        $this->number($this->beta, '+902120000002');

        $this->actingAs($admin)->get(self::ALPHA.'/settings/calling')
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('settings/calling')
                ->has('queues', 1)
                ->where('queues.0.name', 'Sales')
                ->where('queues.0.member_ids', [$agent->id])
                ->where('agents', [['id' => $agent->id, 'name' => 'Ayşe']])
                ->has('numbers', 1)
                ->where('numbers.0', [
                    'id' => $number->id,
                    'e164' => '+902120000001',
                    'inbound_queue_id' => $queue->id,
                    'is_default_caller_id' => false,
                ])
                ->where('prefixes.0.prefix', '+90'));
    }

    public function test_people_without_routing_permission_cannot_open_or_change_calling_settings(): void
    {
        $supervisor = $this->member($this->alpha, Role::Supervisor);
        $queue = $this->queue($this->alpha, 'Sales');

        $this->actingAs($supervisor)->get(self::ALPHA.'/settings/calling')->assertForbidden();
        $this->actingAs($supervisor)->post(self::ALPHA.'/settings/queues', $this->queueInput('Support'))->assertForbidden();
        $this->actingAs($supervisor)->delete(self::ALPHA.'/settings/queues/'.$queue->id)->assertForbidden();
        $this->actingAs($supervisor)->post(self::ALPHA.'/settings/dial-prefixes', ['prefix' => '+90'])->assertForbidden();
    }

    public function test_an_admin_of_one_tenant_has_no_calling_settings_on_another(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);

        $this->actingAs($admin)->get(self::BETA.'/settings/calling')->assertForbidden();
    }

    public function test_an_admin_creates_a_queue_and_it_is_audited(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);

        $this->actingAs($admin)->post(self::ALPHA.'/settings/queues', $this->queueInput('  Support  '))
            ->assertRedirect()->assertSessionHasNoErrors();

        $this->tenants->run($this->alpha->id, function () use ($admin): void {
            $queue = CallQueue::query()->sole();
            $this->assertSame('Support', $queue->name);
            $event = AuditEvent::query()->where('action', 'routing.queue.created')->sole();
            $this->assertSame($admin->id, $event->actor_id);
            $this->assertSame($queue->id, $event->target_id);
        });
    }

    public function test_queue_names_are_unique_within_a_tenant_only(): void
    {
        $this->queue($this->beta, 'Support');
        $admin = $this->member($this->alpha, Role::Admin);

        $this->actingAs($admin)->post(self::ALPHA.'/settings/queues', $this->queueInput('Support'))->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(self::ALPHA.'/settings/queues', $this->queueInput('Support'))->assertSessionHasErrors('name');
    }

    public function test_queue_timings_stay_within_bounds(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);

        $this->actingAs($admin)->post(self::ALPHA.'/settings/queues', ['name' => 'Fast', 'ring_timeout_seconds' => 4, 'max_wait_seconds' => 3601])
            ->assertSessionHasErrors(['ring_timeout_seconds', 'max_wait_seconds']);
    }

    public function test_an_admin_updates_a_queue_with_before_and_after_in_the_audit_log(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $queue = $this->queue($this->alpha, 'Sales');

        $this->actingAs($admin)->put(self::ALPHA.'/settings/queues/'.$queue->id, ['name' => 'Sales TR', 'ring_timeout_seconds' => 15, 'max_wait_seconds' => 120])
            ->assertSessionHasNoErrors();

        $this->tenants->run($this->alpha->id, function () use ($queue): void {
            $this->assertSame(15, $queue->fresh()?->ring_timeout_seconds);
            $context = AuditEvent::query()->where('action', 'routing.queue.updated')->sole()->context;
            $this->assertSame('Sales', $context['before']['name']);
            $this->assertSame('Sales TR', $context['after']['name']);
        });
    }

    public function test_deleting_a_queue_leaves_its_numbers_without_a_queue(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $queue = $this->queue($this->alpha, 'Sales');
        $number = $this->number($this->alpha, '+902120000001', $queue);

        $this->actingAs($admin)->delete(self::ALPHA.'/settings/queues/'.$queue->id)->assertRedirect();

        $this->tenants->run($this->alpha->id, function () use ($number): void {
            $this->assertSame(0, CallQueue::query()->count());
            $this->assertNull($number->fresh()?->inbound_queue_id);
            $this->assertSame(1, AuditEvent::query()->where('action', 'routing.queue.deleted')->count());
        });
    }

    public function test_another_tenants_queue_is_not_found(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $foreign = $this->queue($this->beta, 'Beta queue');

        $this->actingAs($admin)->put(self::ALPHA.'/settings/queues/'.$foreign->id, $this->queueInput('Taken'))->assertNotFound();
        $this->actingAs($admin)->delete(self::ALPHA.'/settings/queues/'.$foreign->id)->assertNotFound();
        $this->assertSame('Beta queue', $this->tenants->run($this->beta->id, fn () => $foreign->fresh()?->name));
    }

    public function test_an_admin_sets_the_agents_of_a_queue(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $ayse = $this->member($this->alpha, Role::Agent, 'Ayşe');
        $can = $this->member($this->alpha, Role::Agent, 'Can');
        $queue = $this->queue($this->alpha, 'Sales');
        $this->tenants->run($this->alpha->id, fn () => $queue->members()->attach($ayse->id));

        $this->actingAs($admin)->put(self::ALPHA.'/settings/queues/'.$queue->id.'/members', ['user_ids' => [$can->id]])
            ->assertSessionHasNoErrors();

        $this->tenants->run($this->alpha->id, function () use ($queue, $ayse, $can): void {
            $this->assertSame([$can->id], $queue->members()->pluck('users.id')->all());
            $context = AuditEvent::query()->where('action', 'routing.queue.members_changed')->sole()->context;
            $this->assertSame(['added' => [$can->id], 'removed' => [$ayse->id]], $context);
        });
    }

    public function test_only_this_tenants_call_handlers_can_join_a_queue(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $billing = $this->member($this->alpha, Role::Billing);
        $foreignAgent = $this->member($this->beta, Role::Agent);
        $queue = $this->queue($this->alpha, 'Sales');

        $this->actingAs($admin)->put(self::ALPHA.'/settings/queues/'.$queue->id.'/members', ['user_ids' => [$billing->id]])
            ->assertSessionHasErrors('user_ids.0');
        $this->actingAs($admin)->put(self::ALPHA.'/settings/queues/'.$queue->id.'/members', ['user_ids' => [$foreignAgent->id]])
            ->assertSessionHasErrors('user_ids.0');

        $this->assertSame(0, $this->tenants->run($this->alpha->id, fn () => $queue->members()->count()));
    }

    public function test_an_admin_routes_a_number_to_a_queue_and_moves_the_default_caller_id(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $queue = $this->queue($this->alpha, 'Sales');
        $old = $this->number($this->alpha, '+902120000001', default: true);
        $new = $this->number($this->alpha, '+902120000002');

        $this->actingAs($admin)->put(self::ALPHA.'/settings/numbers/'.$new->id, [
            'inbound_queue_id' => $queue->id,
            'is_default_caller_id' => true,
            // Platform data: ignored even when sent.
            'e164' => '+900000000000',
            'carrier_route_set' => 999,
        ])->assertSessionHasNoErrors();

        $this->tenants->run($this->alpha->id, function () use ($old, $new, $queue): void {
            $fresh = $new->fresh();
            $this->assertNotNull($fresh);
            $this->assertSame($queue->id, $fresh->inbound_queue_id);
            $this->assertTrue($fresh->is_default_caller_id);
            $this->assertSame('+902120000002', $fresh->e164);
            $this->assertSame(100, $fresh->carrier_route_set);
            $this->assertFalse($old->fresh()?->is_default_caller_id);
            $this->assertSame(1, AuditEvent::query()->where('action', 'routing.number.updated')->count());
        });
    }

    public function test_a_number_cannot_ring_another_tenants_queue(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $foreign = $this->queue($this->beta, 'Beta queue');
        $number = $this->number($this->alpha, '+902120000001');

        $this->actingAs($admin)->put(self::ALPHA.'/settings/numbers/'.$number->id, ['inbound_queue_id' => $foreign->id, 'is_default_caller_id' => false])
            ->assertSessionHasErrors('inbound_queue_id');
    }

    public function test_another_tenants_number_is_not_found(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $foreign = $this->number($this->beta, '+902120000009');

        $this->actingAs($admin)->put(self::ALPHA.'/settings/numbers/'.$foreign->id, ['inbound_queue_id' => null, 'is_default_caller_id' => true])
            ->assertNotFound();
    }

    public function test_an_admin_allows_and_removes_destinations(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);

        $this->actingAs($admin)->post(self::ALPHA.'/settings/dial-prefixes', ['prefix' => '+44'])->assertSessionHasNoErrors();
        $this->actingAs($admin)->post(self::ALPHA.'/settings/dial-prefixes', ['prefix' => '+44'])->assertSessionHasErrors('prefix');

        $prefix = $this->tenants->run($this->alpha->id, fn () => OutboundDialPrefix::query()->sole());
        $this->actingAs($admin)->delete(self::ALPHA.'/settings/dial-prefixes/'.$prefix->id)->assertRedirect();

        $this->tenants->run($this->alpha->id, function (): void {
            $this->assertSame(0, OutboundDialPrefix::query()->count());
            $this->assertSame(
                ['routing.dial_prefix.added', 'routing.dial_prefix.removed'],
                AuditEvent::query()->where('action', 'like', 'routing.dial_prefix.%')->orderBy('id')->pluck('action')->all(),
            );
        });
    }

    public function test_destinations_must_be_country_or_area_codes(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);

        foreach (['90', '+0', '+12345678', '+9a', ''] as $bad) {
            $this->actingAs($admin)->post(self::ALPHA.'/settings/dial-prefixes', ['prefix' => $bad])->assertSessionHasErrors('prefix');
        }
    }

    public function test_another_tenants_destination_cannot_be_removed(): void
    {
        $admin = $this->member($this->alpha, Role::Admin);
        $foreign = $this->prefix($this->beta, '+90');

        $this->actingAs($admin)->delete(self::ALPHA.'/settings/dial-prefixes/'.$foreign->id)->assertNotFound();
        $this->assertSame(1, $this->tenants->run($this->beta->id, fn () => OutboundDialPrefix::query()->count()));
    }

    /** @return array{name: string, ring_timeout_seconds: int, max_wait_seconds: int} */
    private function queueInput(string $name): array
    {
        return ['name' => $name, 'ring_timeout_seconds' => 20, 'max_wait_seconds' => 300];
    }

    private function queue(Tenant $tenant, string $name): CallQueue
    {
        return $this->tenants->run($tenant->id, fn (): CallQueue => CallQueue::query()->create($this->queueInput($name)));
    }

    private function number(Tenant $tenant, string $e164, ?CallQueue $queue = null, bool $default = false): PhoneNumber
    {
        return $this->tenants->run($tenant->id, fn (): PhoneNumber => PhoneNumber::query()->create([
            'e164' => $e164,
            'carrier_route_set' => 100,
            'inbound_queue_id' => $queue?->id,
            'is_default_caller_id' => $default,
        ]));
    }

    private function prefix(Tenant $tenant, string $prefix): OutboundDialPrefix
    {
        return $this->tenants->run($tenant->id, fn (): OutboundDialPrefix => OutboundDialPrefix::query()->create(['prefix' => $prefix]));
    }

    private function member(Tenant $tenant, Role $role, string $name = 'Someone'): User
    {
        return $this->tenants->run($tenant->id, function () use ($role, $name): User {
            $user = User::factory()->create([
                'name' => $name,
                'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
                'two_factor_confirmed_at' => now(),
            ]);
            $this->app->make(AssignRoles::class)->sync($user, [$role], null);

            return $user;
        });
    }
}
