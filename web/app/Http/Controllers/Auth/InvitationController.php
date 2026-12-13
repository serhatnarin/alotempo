<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Fortify\PasswordValidationRules;
use App\Http\Controllers\Controller;
use App\Invitations\AcceptInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

/** Accepting an invitation: choose a name and password, then set up 2FA (ADR-0039). */
final class InvitationController extends Controller
{
    use PasswordValidationRules;

    public function show(string $token, AcceptInvitation $accept): Response
    {
        $invitation = $accept->find($token) ?? abort(404);

        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'name' => $invitation->name,
            'email' => $invitation->email,
        ]);
    }

    public function store(Request $request, string $token, AcceptInvitation $accept): RedirectResponse
    {
        $invitation = $accept->find($token) ?? abort(404);

        /** @var array{name: string, password: string} $input */
        $input = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'password' => $this->passwordRules(),
        ]);

        $user = $accept($invitation, $input['name'], $input['password']);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('security.two-factor');
    }
}
