<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Http\Controllers\Platform\SamlController;
use App\Mail\UserInvitationMail;
use App\Models\AuditEvent;
use App\Models\PlatformAuditEvent;
use App\Models\PlatformStaff;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\FakeIdentityCenter;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** The platform administration console and its Identity Center sign-in (ADR-0048). */
final class ConsoleTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string HOST = 'admin.alotempo.test';

    private const string CONSOLE = 'https://'.self::HOST;

    private const string STAFF_ID = '93a4f8c2-1071-70aa-5b3e-0c1d2e3f4a5b';

    private FakeIdentityCenter $idp;

    private TenantContext $tenants;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->idp = FakeIdentityCenter::instance();
        config([
            'platform.console.host' => self::HOST,
            'platform.saml.idp.entity_id' => FakeIdentityCenter::ENTITY_ID,
            'platform.saml.idp.sso_url' => FakeIdentityCenter::SSO_URL,
            'platform.saml.idp.certificate' => $this->idp->certificateBody(),
        ]);
        $this->tenants = $this->app->make(TenantContext::class);
    }

    public function test_the_console_does_not_exist_on_tenant_hosts_or_when_not_configured(): void
    {
        $this->app->make(ProvisionTenant::class)('alpha', 'Alpha', 'alpha.alotempo.test');

        $this->get('https://alpha.alotempo.test/console/tenants')->assertNotFound();
        $this->get('https://alpha.alotempo.test/saml/login')->assertNotFound();

        config(['platform.saml.idp.certificate' => '']);
        $this->get(self::CONSOLE.'/saml/login')->assertNotFound();
        $this->get(self::CONSOLE.'/console/tenants')->assertNotFound();
    }

    public function test_a_guest_is_sent_to_identity_center(): void
    {
        $this->get(self::CONSOLE.'/console/tenants')->assertRedirect(self::CONSOLE.'/saml/login');

        $response = $this->get(self::CONSOLE.'/saml/login');
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(FakeIdentityCenter::SSO_URL.'?SAMLRequest=', $location);

        $cookie = $response->getCookie(SamlController::REQUEST_COOKIE);
        $this->assertNotNull($cookie);
        $this->assertSame('/saml/acs', $cookie->getPath());
        $this->assertTrue($cookie->isSecure());
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('none', $cookie->getSameSite());
    }

    public function test_the_service_provider_metadata_names_the_console_endpoints(): void
    {
        $this->get(self::CONSOLE.'/saml/metadata')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/samlmetadata+xml')
            ->assertSee('entityID="'.self::CONSOLE.'/saml/metadata"', false)
            ->assertSee('Location="'.self::CONSOLE.'/saml/acs"', false);
    }

    public function test_allowed_staff_sign_in_and_the_sign_in_is_audited(): void
    {
        $staff = $this->allowStaff();

        $this->signIn(name: 'Serhat N')->assertRedirect(self::CONSOLE.'/console/tenants');
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->assertGuest('web');

        $staff->refresh();
        $this->assertSame('Serhat N', $staff->display_name);
        $this->assertNotNull($staff->last_signed_in_at);
        $event = PlatformAuditEvent::query()->where('action', 'platform.sign_in.succeeded')->sole();
        $this->assertSame($staff->id, $event->staff_id);

        $this->get(self::CONSOLE.'/console/tenants')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('console/tenants')->where('staff.name', 'Serhat N'));
    }

    public function test_people_not_on_the_allow_list_or_disabled_are_refused(): void
    {
        $this->signIn()->assertForbidden();
        $this->assertGuest('staff');

        $staff = $this->allowStaff();
        $staff->forceFill(['disabled_at' => now()])->save();
        $this->signIn()->assertForbidden();
        $this->assertGuest('staff');

        $this->assertSame(
            ['not_allowed', 'disabled'],
            PlatformAuditEvent::query()->where('action', 'platform.sign_in.refused')->orderBy('sequence')->get()
                ->map(fn (PlatformAuditEvent $event): mixed => $event->context['reason'] ?? null)->all(),
        );
    }

    public function test_forged_replayed_or_misdirected_responses_are_rejected(): void
    {
        $this->allowStaff();
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $this->assertNotFalse($other);

        $this->signIn(options: ['sign' => false])->assertForbidden();
        $this->signIn(options: ['signing_key' => $other])->assertForbidden();
        $this->signIn(options: ['audience' => 'https://elsewhere.test/saml/metadata'])->assertForbidden();
        $this->signIn(options: ['destination' => 'https://elsewhere.test/saml/acs'])->assertForbidden();
        $this->signIn(options: ['not_on_or_after' => CarbonImmutable::now()->subMinutes(10)])->assertForbidden();
        $this->signIn(inResponseTo: '_someone-elses-request')->assertForbidden();

        // A response posted without the browser's pending request.
        $this->post(self::CONSOLE.'/saml/acs', [
            'SAMLResponse' => $this->idp->response(self::HOST, '_x', self::STAFF_ID),
        ])->assertForbidden();
        $this->assertGuest('staff');

        // The same valid assertion twice: the second is a replay.
        $this->signIn(options: ['assertion_id' => '_replayed-assertion'])->assertRedirect();
        $this->post(self::CONSOLE.'/console/sign-out');
        $this->signIn(options: ['assertion_id' => '_replayed-assertion'])->assertForbidden();
        $this->assertGuest('staff');

        $this->assertSame(8, PlatformAuditEvent::query()->where('action', 'platform.sign_in.rejected')->count());
    }

    public function test_staff_sessions_end_after_the_idle_limit(): void
    {
        $this->allowStaff();
        $this->signIn()->assertRedirect();

        $this->travel(31)->minutes();
        $this->get(self::CONSOLE.'/console/tenants')->assertRedirect(self::CONSOLE.'/console/signed-out');
        $this->assertGuest('staff');
    }

    public function test_staff_sessions_end_when_the_staff_member_is_disabled(): void
    {
        $staff = $this->allowStaff();
        $this->signIn()->assertRedirect();

        $staff->forceFill(['disabled_at' => now()])->save();
        // A real request loads the staff member afresh; drop the guard's
        // in-memory copy from the sign-in request to do the same here.
        $this->app->make('auth')->forgetGuards();
        $this->get(self::CONSOLE.'/console/tenants')->assertRedirect(self::CONSOLE.'/console/signed-out');
        $this->assertGuest('staff');
    }

    public function test_staff_create_a_call_centre_audited_in_both_logs(): void
    {
        $staff = $this->allowStaff();
        $this->signIn()->assertRedirect();

        $this->post(self::CONSOLE.'/console/tenants', [
            'slug' => 'omnipulse', 'name' => 'Omnipulse', 'host' => 'omnipulse.alotempo.test', 'locale' => 'tr',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $directory = $this->get(self::CONSOLE.'/console/tenants')->assertOk();
        $directory->assertInertia(fn (Assert $page) => $page
            ->has('tenants', 1)
            ->where('tenants.0.slug', 'omnipulse')
            ->where('tenants.0.hosts', ['omnipulse.alotempo.test']));

        $platformEvent = PlatformAuditEvent::query()->where('action', 'platform.tenant.provisioned')->sole();
        $this->assertSame($staff->id, $platformEvent->staff_id);
        $tenantId = (string) $platformEvent->tenant_id;

        $tenantEvent = $this->tenants->run($tenantId, fn () => AuditEvent::query()->where('action', 'platform.tenant.provisioned')->sole());
        $this->assertSame('platform_staff', $tenantEvent->actor_type);
        $this->assertSame($staff->id, $tenantEvent->actor_id);
    }

    public function test_tenant_creation_rejects_taken_names_and_the_console_host(): void
    {
        $this->app->make(ProvisionTenant::class)('alpha', 'Alpha', 'alpha.alotempo.test');
        $this->allowStaff();
        $this->signIn()->assertRedirect();

        $this->post(self::CONSOLE.'/console/tenants', ['slug' => 'alpha', 'name' => 'Again', 'host' => 'again.alotempo.test', 'locale' => 'en'])
            ->assertSessionHasErrors('slug');
        $this->post(self::CONSOLE.'/console/tenants', ['slug' => 'again', 'name' => 'Again', 'host' => 'alpha.alotempo.test', 'locale' => 'en'])
            ->assertSessionHasErrors('host');
        $this->post(self::CONSOLE.'/console/tenants', ['slug' => 'again', 'name' => 'Again', 'host' => self::HOST, 'locale' => 'en'])
            ->assertSessionHasErrors('host');
        $this->post(self::CONSOLE.'/console/tenants', ['slug' => 'Bad Slug', 'name' => 'Again', 'host' => 'again.alotempo.test', 'locale' => 'de'])
            ->assertSessionHasErrors(['slug', 'locale']);

        $this->assertSame(0, PlatformAuditEvent::query()->where('action', 'platform.tenant.provisioned')->count());
    }

    public function test_staff_invite_a_first_owner_without_the_address_reaching_the_audit_logs(): void
    {
        $tenant = $this->app->make(ProvisionTenant::class)('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $this->allowStaff();
        $this->signIn()->assertRedirect();

        $this->post(self::CONSOLE."/console/tenants/{$tenant->id}/owner-invitations", [
            'email' => 'owner@alpha.example', 'name' => 'Alpha Owner', 'locale' => 'en',
        ])->assertSessionHasNoErrors()->assertRedirect();

        Mail::assertSent(UserInvitationMail::class, fn (UserInvitationMail $mail): bool => $mail->hasTo('owner@alpha.example')
            && $mail->tenantName === 'Alpha Contact Centre'
            && str_contains($mail->url, '://alpha.alotempo.test/invitations/'));

        $platformEvent = PlatformAuditEvent::query()->where('action', 'platform.tenant.owner_invited')->sole();
        $this->assertSame($tenant->id, $platformEvent->tenant_id);
        $this->assertStringNotContainsString('owner@alpha.example', (string) json_encode($platformEvent->context));
        $tenantEvents = $this->tenants->run($tenant->id, fn () => AuditEvent::query()->where('action', 'platform.tenant.owner_invited')->get());
        $this->assertCount(1, $tenantEvents);
        $this->assertStringNotContainsString('owner@alpha.example', (string) json_encode($tenantEvents->first()?->context));
    }

    public function test_owner_invitations_need_an_existing_active_tenant(): void
    {
        $this->allowStaff();
        $this->signIn()->assertRedirect();

        $this->post(self::CONSOLE.'/console/tenants/not-a-uuid/owner-invitations', ['email' => 'a@b.example', 'name' => 'A', 'locale' => 'en'])
            ->assertNotFound();
        $this->post(self::CONSOLE.'/console/tenants/0193b6e0-0000-7000-8000-000000000000/owner-invitations', ['email' => 'a@b.example', 'name' => 'A', 'locale' => 'en'])
            ->assertNotFound();
        Mail::assertNothingSent();
    }

    public function test_signing_out_is_audited(): void
    {
        $staff = $this->allowStaff();
        $this->signIn()->assertRedirect();

        $this->post(self::CONSOLE.'/console/sign-out')->assertRedirect(self::CONSOLE.'/console/signed-out');
        $this->assertGuest('staff');
        $this->assertSame($staff->id, PlatformAuditEvent::query()->where('action', 'platform.sign_out')->sole()->staff_id);
    }

    public function test_the_staff_command_allows_and_disables_by_identity_center_id(): void
    {
        $this->assertSame(0, Artisan::call('platform:staff', ['action' => 'allow', 'user' => self::STAFF_ID]));
        $staff = PlatformStaff::query()->where('identity_center_user_id', self::STAFF_ID)->sole();
        $this->assertTrue($staff->isActive());

        $this->assertSame(0, Artisan::call('platform:staff', ['action' => 'disable', 'user' => self::STAFF_ID]));
        $this->assertFalse($staff->refresh()->isActive());

        $this->assertSame(0, Artisan::call('platform:staff', ['action' => 'allow', 'user' => self::STAFF_ID]));
        $this->assertTrue($staff->refresh()->isActive());

        $this->assertSame(2, Artisan::call('platform:staff', ['action' => 'allow', 'user' => 'someone@example.com']));
        $this->assertSame(2, Artisan::call('platform:staff', ['action' => 'promote', 'user' => self::STAFF_ID]));

        $this->assertSame(
            ['platform.staff.allowed', 'platform.staff.disabled', 'platform.staff.allowed'],
            PlatformAuditEvent::query()->orderBy('sequence')->pluck('action')->all(),
        );
    }

    public function test_the_platform_audit_log_is_append_only(): void
    {
        $this->assertSame(0, Artisan::call('platform:staff', ['action' => 'allow', 'user' => self::STAFF_ID]));
        $event = PlatformAuditEvent::query()->sole();

        foreach ([
            fn () => DB::table('platform_audit_events')->where('id', $event->id)->update(['action' => 'forged']),
            fn () => DB::table('platform_audit_events')->where('id', $event->id)->delete(),
            fn () => DB::statement('TRUNCATE platform_audit_events'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('The platform audit log accepted a change.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_tenant_bound_sessions_cannot_see_or_write_the_platform_audit_log(): void
    {
        $tenant = $this->app->make(ProvisionTenant::class)('alpha', 'Alpha', 'alpha.alotempo.test');
        $this->assertSame(0, Artisan::call('platform:staff', ['action' => 'allow', 'user' => self::STAFF_ID]));

        $this->tenants->run($tenant->id, function (): void {
            $this->assertSame(0, DB::table('platform_audit_events')->count());
            $this->expectException(QueryException::class);
            DB::table('platform_audit_events')->insert(['id' => '0193b6e0-0000-7000-8000-000000000001', 'action' => 'platform.forged', 'hash' => '']);
        });
    }

    private function allowStaff(): PlatformStaff
    {
        return PlatformStaff::query()->create(['identity_center_user_id' => self::STAFF_ID]);
    }

    /**
     * Starts a sign-in in this browser and posts the fake Identity Center's
     * answer to it.
     *
     * @param  array{assertion_id?: string, audience?: string, destination?: string, not_on_or_after?: CarbonImmutable, sign?: bool, signing_key?: \OpenSSLAsymmetricKey}  $options
     * @return TestResponse<Response>
     */
    private function signIn(?string $inResponseTo = null, string $name = 'Test Staff', array $options = []): TestResponse
    {
        $cookie = $this->get(self::CONSOLE.'/saml/login')->getCookie(SamlController::REQUEST_COOKIE);
        $this->assertNotNull($cookie);
        $requestId = (string) $cookie->getValue();

        $response = $this->idp->response(self::HOST, $inResponseTo ?? $requestId, self::STAFF_ID, ['name' => $name] + $options);

        return $this->withCookie(SamlController::REQUEST_COOKIE, $requestId)
            ->post(self::CONSOLE.'/saml/acs', ['SAMLResponse' => $response]);
    }
}
