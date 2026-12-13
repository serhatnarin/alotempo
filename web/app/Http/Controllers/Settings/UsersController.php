<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Authorization\Permission;
use App\Authorization\Role;
use App\Http\Controllers\Controller;
use App\Models\RoleAssignment;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The call centre's people and open invitations (ADR-0039). */
final class UsersController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $viewer */
        $viewer = $request->user();

        $users = User::query()->with('roleAssignments')->orderBy('name')->get()->map(fn (User $user): array => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => array_map(fn (Role $role): string => $role->value, $user->roles()),
            'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
        ]);

        $invitations = $viewer->hasPermission(Permission::UsersManage)
            ? UserInvitation::query()->pending()->orderByDesc('created_at')->get()->map(fn (UserInvitation $invitation): array => [
                'id' => $invitation->id,
                'name' => $invitation->name,
                'email' => $invitation->email,
                'roles' => array_map(fn (Role $role): string => $role->value, $invitation->roles),
                'expires_at' => $invitation->expires_at->toIso8601ZuluString(),
                'expired' => ! $invitation->isOpen(),
            ])
            : [];

        $grantable = array_values(array_filter(
            Role::cases(),
            fn (Role $role): bool => $role !== Role::Owner || $viewer->hasPermission(Permission::OwnersAssign),
        ));

        return Inertia::render('settings/users', [
            'users' => $users,
            'invitations' => $invitations,
            'grantableRoles' => array_map(fn (Role $role): string => $role->value, $grantable),
            'ownerCount' => RoleAssignment::query()->where('role', Role::Owner->value)->count(),
        ]);
    }
}
