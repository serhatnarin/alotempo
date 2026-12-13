<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Authorization\AssignRoles;
use App\Authorization\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Changing a person's roles; AssignRoles enforces the owner rules (ADR-0038). */
final class UserRolesController extends Controller
{
    public function update(Request $request, User $user, AssignRoles $assign): RedirectResponse
    {
        /** @var array{roles: list<string>} $input */
        $input = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'distinct', Rule::enum(Role::class)],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $assign->sync($user, array_map(Role::from(...), $input['roles']), $actor);

        return back()->with('status', __('Roles updated.'));
    }
}
