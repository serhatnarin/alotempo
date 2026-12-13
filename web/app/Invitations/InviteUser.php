<?php

declare(strict_types=1);

namespace App\Invitations;

use App\Audit\ActorType;
use App\Audit\AuditLog;
use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Mail\UserInvitationMail;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserInvitation;
use App\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invites a person to the bound tenant with a set of roles (ADR-0039).
 *
 * The one-time link carries 256 bits of randomness; only its SHA-256 is
 * stored. Re-inviting an address replaces its open invitation, so only the
 * newest link works.
 */
final readonly class InviteUser
{
    public const int VALID_DAYS = 7;

    public function __construct(
        private ConnectionInterface $connection,
        private TenantContext $tenants,
        private AssignRoles $roles,
        private AuditLog $audit,
        private Mailer $mailer,
    ) {}

    /**
     * @param  list<Role>  $roles
     */
    public function __invoke(string $email, string $name, string $locale, array $roles, ?User $actor): UserInvitation
    {
        $email = Str::lower(trim($email));
        $this->roles->assertMayGrant($roles, $actor);

        if (User::query()->whereRaw('lower(email) = ?', [$email])->exists()) {
            throw ValidationException::withMessages(['email' => __('Someone with this address already belongs to this call centre.')]);
        }

        $token = Str::random(64);

        $invitation = $this->connection->transaction(function () use ($email, $name, $locale, $roles, $actor, $token): UserInvitation {
            UserInvitation::query()->pending()->whereRaw('lower(email) = ?', [$email])
                ->update(['revoked_at' => CarbonImmutable::now()]);

            $invitation = UserInvitation::query()->create([
                'email' => $email,
                'name' => $name,
                'locale' => $locale,
                'roles' => $roles,
                'token_hash' => hash('sha256', $token),
                'invited_by' => $actor?->id,
                'expires_at' => CarbonImmutable::now()->addDays(self::VALID_DAYS),
            ]);

            $this->audit->record('users.invitation.sent', target: $invitation, context: [
                'roles' => array_map(fn (Role $r): string => $r->value, $roles),
            ], actorType: $actor === null ? ActorType::System : null);

            return $invitation;
        });

        $tenant = Tenant::query()->findOrFail($this->tenants->requireId());
        $this->mailer->to($email)->send(new UserInvitationMail(
            tenantName: $tenant->name,
            inviteeName: $name,
            url: InvitationUrl::for($tenant, $token),
            expiresAt: $invitation->expires_at,
            mailLocale: $locale,
        ));

        return $invitation;
    }
}
