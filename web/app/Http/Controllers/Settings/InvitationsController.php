<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Audit\AuditLog;
use App\Authorization\Role;
use App\Http\Controllers\Controller;
use App\Invitations\InviteUser;
use App\Models\User;
use App\Models\UserInvitation;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Sending and revoking invitations; needs users.manage (ADR-0039). */
final class InvitationsController extends Controller
{
    public function store(Request $request, InviteUser $invite): RedirectResponse
    {
        /** @var array{email: string, name: string, locale: string, roles: list<string>} $input */
        $input = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'name' => ['required', 'string', 'max:255'],
            'locale' => ['required', Rule::in(['en', 'tr'])],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'distinct', Rule::enum(Role::class)],
        ]);

        /** @var User $actor */
        $actor = $request->user();
        $invite($input['email'], $input['name'], $input['locale'], array_map(Role::from(...), $input['roles']), $actor);

        return back()->with('status', __('Invitation sent.'));
    }

    public function destroy(UserInvitation $invitation, AuditLog $audit): RedirectResponse
    {
        if ($invitation->accepted_at === null && $invitation->revoked_at === null) {
            $invitation->forceFill(['revoked_at' => CarbonImmutable::now()])->save();
            $audit->record('users.invitation.revoked', target: $invitation);
        }

        return back()->with('status', __('Invitation withdrawn.'));
    }
}
