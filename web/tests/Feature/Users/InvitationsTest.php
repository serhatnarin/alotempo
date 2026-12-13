<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Mail\UserInvitationMail;
use App\Models\AuditEvent;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

/** Inviting people, accepting invitations and changing roles (ADR-0039). */
final class InvitationsTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private const string BETA = 'http://beta.alotempo.test';

    private Tenant $alpha;

    private Tenant $beta;

    private TenantContext $tenants;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $this->beta = $provision('beta', 'Beta Çağrı Merkezi', 'beta.alotempo.test', 'tr');
        $this->tenants = $this->app->make(TenantContext::class);

        $this->owner = $this->tenants->run($this->alpha->id, function (): User {
            $owner = $this->userWithTwoFactor(['email' => 'owner@alpha.test']);
            $this->app->make(AssignRoles::class)->sync($owner, [Role::Owner], null);

            return $owner;
        });
    }

    public function test_an_owner_invites_an_agent_who_joins_and_must_set_up_two_factor(): void
    {
        $this->actingAs($this->owner)
            ->post(self::ALPHA.'/settings/invitations', ['name' => 'Ayşe Agent', 'email' => 'Ayse@Example.test', 'locale' => 'tr', 'roles' => ['agent']])
            ->assertSessionHasNoErrors()->assertRedirect();

        $url = null;
        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$url): bool {
            $url = $mail->url;

            return $mail->hasTo('ayse@example.test') && $mail->locale === 'tr' && $mail->tenantName === 'Alpha Contact Centre';
        });
        $this->assertIsString($url);
        $this->assertStringStartsWith(self::ALPHA.'/invitations/', $url);
        $token = basename($url);

        $stored = $this->tenants->run($this->alpha->id, fn () => UserInvitation::query()->firstOrFail());
        $this->assertSame(hash('sha256', $token), $stored->token_hash);

        $this->post(self::ALPHA.'/logout');
        $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/accept-invitation')->where('email', 'ayse@example.test'));

        $password = Str::password(24);
        $this->post($url, ['name' => 'Ayşe', 'password' => $password, 'password_confirmation' => $password])
            ->assertRedirect(self::ALPHA.'/security/two-factor');

        $agent = $this->tenants->run($this->alpha->id, fn () => User::query()->with('roleAssignments')->where('email', 'ayse@example.test')->firstOrFail());
        $this->assertAuthenticatedAs($agent);
        $this->assertSame([Role::Agent], $agent->roles());
        $this->assertSame('tr', $agent->locale);

        // The link works once.
        $this->post(self::ALPHA.'/logout');
        $this->get($url)->assertNotFound();

        $actions = $this->tenants->run($this->alpha->id, fn () => AuditEvent::query()->orderBy('sequence')->pluck('action')->all());
        $this->assertContains('users.invitation.sent', $actions);
        $this->assertContains('users.invitation.accepted', $actions);
        $this->assertContains('rbac.roles.changed', $actions);
    }

    public function test_an_invitation_link_only_works_on_its_own_tenant_and_before_it_expires(): void
    {
        $this->actingAs($this->owner)->post(self::ALPHA.'/settings/invitations', ['name' => 'X', 'email' => 'x@example.test', 'locale' => 'en', 'roles' => ['agent']]);
        $token = '';
        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$token): bool {
            $token = basename($mail->url);

            return true;
        });
        $this->post(self::ALPHA.'/logout');

        $this->get(self::BETA.'/invitations/'.$token)->assertNotFound();
        $this->get(self::ALPHA.'/invitations/not-a-token')->assertNotFound();

        CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(8));
        $this->get(self::ALPHA.'/invitations/'.$token)->assertNotFound();
        CarbonImmutable::setTestNow();
    }

    public function test_re_inviting_replaces_the_open_link_and_withdrawn_links_stop_working(): void
    {
        $send = fn () => $this->actingAs($this->owner)->post(self::ALPHA.'/settings/invitations', ['name' => 'X', 'email' => 'x@example.test', 'locale' => 'en', 'roles' => ['agent']]);
        $send();
        $send();

        $tokens = [];
        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail) use (&$tokens): bool {
            $tokens[] = basename($mail->url);

            return true;
        });
        $this->assertCount(2, $tokens);

        $open = $this->tenants->run($this->alpha->id, fn () => UserInvitation::query()->pending()->get());
        $this->assertCount(1, $open);

        $this->actingAs($this->owner)->delete(self::ALPHA.'/settings/invitations/'.$open->firstOrFail()->id)->assertRedirect();
        $this->post(self::ALPHA.'/logout');
        $this->get(self::ALPHA.'/invitations/'.$tokens[0])->assertNotFound();
        $this->get(self::ALPHA.'/invitations/'.$tokens[1])->assertNotFound();
    }

    public function test_only_permitted_people_invite_and_nobody_grants_more_than_they_may(): void
    {
        [$agent, $admin] = $this->tenants->run($this->alpha->id, function (): array {
            $assign = $this->app->make(AssignRoles::class);
            $agent = $this->userWithTwoFactor();
            $assign->sync($agent, [Role::Agent], null);
            $admin = $this->userWithTwoFactor();
            $assign->sync($admin, [Role::Admin], null);

            return [$agent, $admin];
        });

        $this->actingAs($agent)->get(self::ALPHA.'/settings/users')->assertForbidden();
        $this->actingAs($agent)->post(self::ALPHA.'/settings/invitations', ['name' => 'X', 'email' => 'x@example.test', 'locale' => 'en', 'roles' => ['agent']])->assertForbidden();

        $this->actingAs($admin)->post(self::ALPHA.'/settings/invitations', ['name' => 'X', 'email' => 'x@example.test', 'locale' => 'en', 'roles' => ['owner']])
            ->assertSessionHasErrors('roles');
        $this->actingAs($admin)->post(self::ALPHA.'/settings/invitations', ['name' => 'X', 'email' => 'owner@alpha.test', 'locale' => 'en', 'roles' => ['agent']])
            ->assertSessionHasErrors('email');
        Mail::assertNothingSent();

        $this->actingAs($admin)->get(self::ALPHA.'/settings/users')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('settings/users')
            ->where('grantableRoles', ['admin', 'supervisor', 'qa', 'agent', 'billing', 'read_only'])
            ->has('users', 3));
    }

    public function test_people_and_invitations_of_another_tenant_are_out_of_reach(): void
    {
        [$betaUser, $betaInvitation] = $this->tenants->run($this->beta->id, function (): array {
            $user = User::factory()->create();
            $this->app->make(AssignRoles::class)->sync($user, [Role::Owner], null);
            $invitation = UserInvitation::query()->create([
                'email' => 'y@example.test', 'name' => 'Y', 'locale' => 'tr', 'roles' => [Role::Agent],
                'token_hash' => hash('sha256', 'x'), 'expires_at' => CarbonImmutable::now()->addDay(),
            ]);

            return [$user, $invitation];
        });

        $this->actingAs($this->owner)->put(self::ALPHA."/settings/users/{$betaUser->id}/roles", ['roles' => ['agent']])->assertNotFound();
        $this->actingAs($this->owner)->delete(self::ALPHA."/settings/invitations/{$betaInvitation->id}")->assertNotFound();
        $this->actingAs($this->owner)->get(self::ALPHA.'/settings/users')->assertInertia(fn (Assert $page) => $page->has('users', 1));
    }

    public function test_the_platform_invites_a_tenants_first_owner_by_slug(): void
    {
        $this->assertSame(0, Artisan::call('tenant:invite-owner', ['tenant' => 'beta', 'email' => 'owner@beta.test', 'name' => 'Beta Owner']));
        Mail::assertSent(UserInvitationMail::class, fn (UserInvitationMail $mail): bool => $mail->hasTo('owner@beta.test')
            && $mail->locale === 'tr' && str_starts_with($mail->url, self::BETA.'/invitations/'));
        $this->assertStringNotContainsString('/invitations/', Artisan::output());

        $this->assertSame(1, Artisan::call('tenant:invite-owner', ['tenant' => 'nobody', 'email' => 'a@b.test', 'name' => 'A']));

        $invitation = $this->tenants->run($this->beta->id, fn () => UserInvitation::query()->firstOrFail());
        $this->assertSame([Role::Owner], $invitation->roles);
        $this->assertNull($invitation->invited_by);
    }

    public function test_the_invitation_mail_renders_in_turkish(): void
    {
        $mail = new UserInvitationMail('Beta Çağrı Merkezi', 'Ayşe', 'https://beta.alotempo.test/invitations/abc', CarbonImmutable::parse('2026-12-20 10:00:00'), 'tr');

        $mail->assertSeeInHtml('Daveti kabul et');
        $mail->assertSeeInHtml('2026-12-20 10:00');
        $mail->assertHasSubject("alotempo'da Beta Çağrı Merkezi ekibine davet edildiniz");
    }

    /** @param  array<string, mixed>  $attributes */
    private function userWithTwoFactor(array $attributes = []): User
    {
        return User::factory()->create([
            ...$attributes,
            'two_factor_secret' => encrypt((new Google2FA)->generateSecretKey()),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
