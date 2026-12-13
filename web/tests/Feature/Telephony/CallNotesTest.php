<?php

declare(strict_types=1);

namespace Tests\Feature\Telephony;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Models\AuditEvent;
use App\Models\CallNote;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** Wrap-up notes (ADR-0044). */
final class CallNotesTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private const string NOTE = 'Customer wants a callback on Monday about invoice 42.';

    private Tenant $alpha;

    private Tenant $beta;

    private TenantContext $tenants;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-13T12:00:00Z');
        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $this->beta = $provision('beta', 'Beta Çağrı Merkezi', 'beta.alotempo.test', 'tr');
        $this->tenants = $this->app->make(TenantContext::class);
        // Call records are written only by call control; this test class may
        // create them inside its rolled-back transaction (see CallsPageTest).
        DB::connection('pgsql_owner')->statement('GRANT INSERT ON call_records TO alotempo_app');
    }

    protected function tearDown(): void
    {
        DB::connection('pgsql_owner')->statement('REVOKE INSERT ON call_records FROM alotempo_app');
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_the_agent_writes_a_note_that_is_stored_encrypted_and_audited_without_its_text(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $call = $this->callRecord($this->alpha, $agent, endedMinutesAgo: 2);

        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$call}/note", ['body' => self::NOTE])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$call}/note", ['body' => self::NOTE.' Done.'])->assertOk();

        $this->tenants->run($this->alpha->id, function () use ($call, $agent): void {
            $note = CallNote::query()->sole();
            $this->assertSame(self::NOTE.' Done.', $note->body);
            $this->assertSame($agent->id, $note->user_id);
            $stored = (string) DB::table('call_notes')->value('body');
            $this->assertStringNotContainsString('invoice', $stored);

            $events = AuditEvent::query()->where('action', 'like', 'calls.note.%')->orderBy('id')->get();
            $this->assertSame(['calls.note.written', 'calls.note.changed'], $events->pluck('action')->all());
            $this->assertSame($call, $events->first()?->target_id);
            $this->assertStringNotContainsString('invoice', json_encode($events->pluck('context'), JSON_THROW_ON_ERROR));
        });
    }

    public function test_the_desk_gets_the_agents_last_finished_call_with_its_note(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $this->callRecord($this->alpha, $agent, endedMinutesAgo: 30);
        $latest = $this->callRecord($this->alpha, $agent, endedMinutesAgo: 1);
        $this->callRecord($this->alpha, $this->member($this->alpha, Role::Agent), endedMinutesAgo: 0);
        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$latest}/note", ['body' => self::NOTE])->assertOk();

        $this->actingAs($agent)->getJson(self::ALPHA.'/telephony/last-call')
            ->assertOk()
            ->assertExactJson(['call' => [
                'id' => $latest,
                'direction' => 'inbound',
                'party' => '+90 53******67',
                'ended_at' => '2026-12-13T11:59:00Z',
                'note' => self::NOTE,
            ]]);
    }

    public function test_the_desk_offers_nothing_when_the_last_call_is_more_than_a_day_old(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $this->callRecord($this->alpha, $agent, endedMinutesAgo: 25 * 60);

        $this->actingAs($agent)->getJson(self::ALPHA.'/telephony/last-call')->assertExactJson(['call' => null]);
    }

    public function test_only_the_handling_agent_writes_the_note_within_a_day_of_the_end(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $colleague = $this->member($this->alpha, Role::Agent);
        $recent = $this->callRecord($this->alpha, $agent, endedMinutesAgo: 5);
        $old = $this->callRecord($this->alpha, $agent, endedMinutesAgo: 25 * 60);
        $live = $this->callRecord($this->alpha, $agent, endedMinutesAgo: null);

        $this->actingAs($colleague)->putJson(self::ALPHA."/calls/{$recent}/note", ['body' => self::NOTE])->assertForbidden();
        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$old}/note", ['body' => self::NOTE])->assertForbidden();
        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$live}/note", ['body' => self::NOTE])->assertForbidden();
        $this->assertSame(0, $this->tenants->run($this->alpha->id, fn () => CallNote::query()->count()));
    }

    public function test_notes_are_text_of_at_most_four_thousand_characters(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $call = $this->callRecord($this->alpha, $agent, endedMinutesAgo: 5);

        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$call}/note", ['body' => str_repeat('a', 4001)])->assertUnprocessable();
        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$call}/note", ['body' => ''])->assertUnprocessable();
        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$call}/note", ['body' => str_repeat('a', 4000)])->assertOk();
    }

    public function test_another_tenants_call_and_malformed_ids_are_not_found(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $foreign = $this->callRecord($this->beta, $this->member($this->beta, Role::Agent), endedMinutesAgo: 5);

        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$foreign}/note", ['body' => self::NOTE])->assertNotFound();
        $this->actingAs($agent)->putJson(self::ALPHA.'/calls/not-a-uuid/note', ['body' => self::NOTE])->assertNotFound();
    }

    public function test_supervisors_read_notes_and_reporting_roles_only_see_that_one_exists(): void
    {
        $agent = $this->member($this->alpha, Role::Agent);
        $call = $this->callRecord($this->alpha, $agent, endedMinutesAgo: 5);
        $this->actingAs($agent)->putJson(self::ALPHA."/calls/{$call}/note", ['body' => self::NOTE])->assertOk();

        foreach ([[Role::Supervisor, self::NOTE], [Role::QualityAnalyst, self::NOTE], [Role::ReadOnly, null]] as [$role, $expected]) {
            $this->actingAs($this->member($this->alpha, $role))->get(self::ALPHA.'/calls')
                ->assertInertia(fn (AssertableInertia $page) => $page
                    ->where('calls.data.0.has_note', true)
                    ->where('calls.data.0.note', $expected));
        }
        $this->actingAs($agent)->get(self::ALPHA.'/calls')
            ->assertInertia(fn (AssertableInertia $page) => $page->where('calls.data.0.note', self::NOTE));
    }

    /** @return string the call record id */
    private function callRecord(Tenant $tenant, User $agent, ?int $endedMinutesAgo): string
    {
        $id = (string) Str::uuid7();
        $ended = $endedMinutesAgo === null ? null : CarbonImmutable::now()->subMinutes($endedMinutesAgo);
        $started = ($ended ?? CarbonImmutable::now())->subMinutes(3);
        $this->tenants->run($tenant->id, fn () => DB::table('call_records')->insert([
            'id' => $id,
            'tenant_id' => $tenant->id,
            'direction' => 'inbound',
            'from_e164' => '+905321234567',
            'to_e164' => '+442071234567',
            'user_id' => $agent->id,
            'started_at' => $started,
            'answered_at' => $started->addSeconds(5),
            'ended_at' => $ended,
            'hangup_cause' => $ended === null ? null : 'NORMAL_CLEARING',
        ]));

        return $id;
    }

    private function member(Tenant $tenant, Role $role): User
    {
        return $this->tenants->run($tenant->id, function () use ($role): User {
            $user = User::factory()->create([
                'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
                'two_factor_confirmed_at' => now(),
            ]);
            $this->app->make(AssignRoles::class)->sync($user, [$role], null);

            return $user;
        });
    }
}
