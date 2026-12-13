<?php

declare(strict_types=1);

namespace App\Invitations;

use App\Audit\AuditLog;
use App\Authorization\AssignRoles;
use App\Models\User;
use App\Models\UserInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Turns an open invitation into a user with the invited roles (ADR-0039).
 * The roles were authorised when the invitation was sent.
 */
final readonly class AcceptInvitation
{
    public function __construct(
        private ConnectionInterface $connection,
        private AssignRoles $roles,
        private AuditLog $audit,
    ) {}

    /** Finds the open invitation of the bound tenant for a token, if any. */
    public function find(string $token): ?UserInvitation
    {
        if (preg_match('/^[A-Za-z0-9]{64}$/', $token) !== 1) {
            return null;
        }

        $invitation = UserInvitation::query()->where('token_hash', hash('sha256', $token))->first();

        return $invitation?->isOpen() === true ? $invitation : null;
    }

    public function __invoke(UserInvitation $invitation, string $name, string $password): User
    {
        return $this->connection->transaction(function () use ($invitation, $name, $password): User {
            // Re-read under a row lock: a link used twice in parallel creates one user.
            $locked = UserInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isOpen()) {
                abort(410);
            }

            $user = User::query()->create([
                'name' => $name,
                'email' => $locked->email,
                'password' => $password,
                'locale' => $locked->locale,
            ]);
            $user->forceFill(['email_verified_at' => CarbonImmutable::now()])->save();

            $locked->forceFill(['accepted_at' => CarbonImmutable::now(), 'accepted_user_id' => $user->id])->save();
            $this->roles->sync($user, $locked->roles, null);
            $this->audit->record('users.invitation.accepted', target: $locked, context: ['user_id' => $user->id], actorId: $user->id);

            return $user;
        });
    }
}
