<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\RefreshDatabaseAsOwner;
use Tests\TestCase;

final class AuthenticationTest extends TestCase
{
    use RefreshDatabaseAsOwner;

    private const string ALPHA = 'http://alpha.alotempo.test';

    private const string BETA = 'http://beta.alotempo.test';

    private Tenant $alpha;

    private User $alphaAgent;

    protected function setUp(): void
    {
        parent::setUp();

        $provision = $this->app->make(ProvisionTenant::class);
        $this->alpha = $provision('alpha', 'Alpha Contact Centre', 'alpha.alotempo.test');
        $beta = $provision('beta', 'Beta Çağrı Merkezi', 'beta.alotempo.test', 'tr');

        $tenants = $this->app->make(TenantContext::class);
        $this->alphaAgent = $tenants->run($this->alpha->id, fn (): User => User::factory()->create(['email' => 'agent@alpha.test']));
        $tenants->run($beta->id, fn (): User => User::factory()->create(['email' => 'agent@beta.test']));
    }

    public function test_the_sign_in_page_uses_the_tenant_language(): void
    {
        $this->get(self::ALPHA.'/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('locale', 'en')
            ->where('tenant.name', 'Alpha Contact Centre'));

        $this->get(self::BETA.'/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->where('locale', 'tr')
            ->where('translations.Sign in', 'Giriş yap'));
    }

    public function test_the_sign_in_page_offers_password_reset_only_when_enabled(): void
    {
        $this->get(self::ALPHA.'/login')->assertInertia(fn (Assert $page) => $page->where('canResetPassword', true));
    }

    public function test_an_unknown_host_has_no_sign_in_page(): void
    {
        $this->get('http://nobody.alotempo.test/login')->assertNotFound();
    }

    public function test_a_user_signs_in_and_must_set_up_two_factor_first(): void
    {
        $this->post(self::ALPHA.'/login', ['email' => 'agent@alpha.test', 'password' => 'password'])
            ->assertRedirect(self::ALPHA.'/dashboard');
        $this->assertAuthenticatedAs($this->alphaAgent);

        $this->get(self::ALPHA.'/dashboard')->assertRedirect(self::ALPHA.'/security/two-factor');
        $this->get(self::ALPHA.'/security/two-factor')->assertOk()->assertInertia(fn (Assert $page) => $page->component('security/two-factor'));
    }

    public function test_a_user_cannot_sign_in_on_another_tenants_host(): void
    {
        $this->post(self::BETA.'/login', ['email' => 'agent@alpha.test', 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_user_with_two_factor_is_challenged_for_a_code(): void
    {
        $this->app->make(TenantContext::class)->run($this->alpha->id, fn () => $this->alphaAgent->forceFill([
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-one'])),
            'two_factor_confirmed_at' => now(),
        ])->save());

        $this->post(self::ALPHA.'/login', ['email' => 'agent@alpha.test', 'password' => 'password'])
            ->assertRedirect(self::ALPHA.'/two-factor-challenge');
        $this->assertGuest();
    }

    public function test_a_user_with_confirmed_two_factor_reaches_the_dashboard(): void
    {
        $this->alphaAgent->forceFill(['two_factor_confirmed_at' => now()]);

        $this->actingAs($this->alphaAgent)
            ->get(self::ALPHA.'/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('auth.user.email', 'agent@alpha.test'));
    }

    public function test_a_signed_in_session_is_restored_inside_the_tenant_on_the_next_request(): void
    {
        // Regression: the tenant must be bound before the user is loaded
        // from the session (middleware priority), or every later request
        // looks signed out.
        $this->post(self::ALPHA.'/login', ['email' => 'agent@alpha.test', 'password' => 'password'])->assertRedirect();
        $this->app['auth']->forgetGuards();

        $this->get(self::ALPHA.'/security/two-factor')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.email', 'agent@alpha.test'));
    }

    public function test_password_reset_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();

        $known = $this->post(self::ALPHA.'/forgot-password', ['email' => 'agent@alpha.test']);
        $unknown = $this->post(self::ALPHA.'/forgot-password', ['email' => 'nobody@alpha.test']);

        $known->assertSessionHasNoErrors()->assertSessionHas('status', __('passwords.sent'));
        $unknown->assertSessionHasNoErrors()->assertSessionHas('status', __('passwords.sent'));
        Notification::assertSentTo($this->alphaAgent, ResetPassword::class);
    }

    public function test_reset_tokens_belong_to_the_tenant_they_were_issued_in(): void
    {
        Notification::fake();

        $this->post(self::ALPHA.'/forgot-password', ['email' => 'agent@alpha.test'])->assertSessionHasNoErrors();

        $tenants = $this->app->make(TenantContext::class);
        $tenants->bind($this->alpha->id);
        $this->assertSame([$this->alpha->id], DB::table('password_reset_tokens')->pluck('tenant_id')->all());

        $tenants->forget();
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }
}
