<?php

declare(strict_types=1);

namespace App\Authorization;

use App\Audit\AuditLog;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Telephony\AgentAvailability;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Validation\ValidationException;

/**
 * The only way roles change (rulebook 03: permission changes are audited).
 *
 * Rules: only someone who may assign owners grants or removes the owner
 * role; a tenant always keeps at least one owner; nobody removes their
 * own owner role (another owner must), so a tenant cannot lock itself out
 * by accident.
 */
final readonly class AssignRoles
{
    public function __construct(
        private ConnectionInterface $connection,
        private AuditLog $audit,
        private AgentAvailability $availability,
    ) {}

    /**
     * Sets a user's roles to exactly the given set.
     *
     * @param  list<Role>  $roles
     */
    public function sync(User $user, array $roles, ?User $actor): void
    {
        $wanted = array_values(array_unique(array_map(fn (Role $r): string => $r->value, $roles)));

        $this->connection->transaction(function () use ($user, $wanted, $actor): void {
            // Serialise role changes per tenant, so the last-owner check
            // cannot race with a concurrent change.
            $this->connection->select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['role_assignments:'.$user->tenant_id]);

            $current = $user->roleAssignments()->pluck('role')->map(fn (Role $r): string => $r->value)->all();
            $added = array_values(array_diff($wanted, $current));
            $removed = array_values(array_diff($current, $wanted));

            if ($added === [] && $removed === []) {
                return;
            }

            $this->authorise($user, $added, $removed, $actor);

            foreach ($added as $role) {
                $user->roleAssignments()->create(['role' => $role, 'assigned_by' => $actor?->id]);
            }
            if ($removed !== []) {
                $user->roleAssignments()->whereIn('role', $removed)->delete();
            }

            $user->forgetPermissions();
            if (! $user->hasPermission(Permission::CallsHandle)) {
                // Out of every queue and offline, so call control stops
                // offering calls in the same transaction.
                $this->availability->withdraw($user);
            }
            $this->audit->record('rbac.roles.changed', target: $user, context: [
                'added' => $added,
                'removed' => $removed,
            ]);
        });
    }

    /**
     * Checks that an actor may hand out these roles, for flows that grant
     * roles later (invitations) and must refuse at request time.
     *
     * @param  list<Role>  $roles
     */
    public function assertMayGrant(array $roles, ?User $actor): void
    {
        $this->authorise(null, array_map(fn (Role $r): string => $r->value, $roles), [], $actor);
    }

    /**
     * @param  list<string>  $added
     * @param  list<string>  $removed
     */
    private function authorise(?User $user, array $added, array $removed, ?User $actor): void
    {
        $owner = Role::Owner->value;
        $touchesOwner = in_array($owner, $added, true) || in_array($owner, $removed, true);

        // A null actor is the platform itself (tenant bootstrap).
        if ($actor !== null) {
            if (! $actor->hasPermission(Permission::RolesAssign)) {
                throw ValidationException::withMessages(['roles' => __('You may not change roles.')]);
            }
            if ($touchesOwner && ! $actor->hasPermission(Permission::OwnersAssign)) {
                throw ValidationException::withMessages(['roles' => __('Only an owner can grant or remove the owner role.')]);
            }
            if (in_array($owner, $removed, true) && $user !== null && $actor->is($user)) {
                throw ValidationException::withMessages(['roles' => __('Another owner must remove your owner role.')]);
            }
        }

        if (in_array($owner, $removed, true)) {
            $owners = RoleAssignment::query()->where('role', $owner)->count();
            if ($owners <= 1) {
                throw ValidationException::withMessages(['roles' => __('A call centre must keep at least one owner.')]);
            }
        }
    }
}
