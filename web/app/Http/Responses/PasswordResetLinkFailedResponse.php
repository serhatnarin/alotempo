<?php

declare(strict_types=1);

namespace App\Http\Responses;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/**
 * Answers a reset request for an unknown address exactly like a successful
 * one, so the form cannot be used to find out who has an account
 * (OWASP ASVS V2 account enumeration). Throttling still reports an error.
 */
final readonly class PasswordResetLinkFailedResponse implements FailedPasswordResetLinkRequestResponse
{
    public function __construct(private string $status) {}

    /** @param  Request  $request */
    public function toResponse($request): JsonResponse|RedirectResponse
    {
        if ($this->status === Password::INVALID_USER) {
            $message = __(Password::RESET_LINK_SENT);

            return $request->wantsJson()
                ? new JsonResponse(['message' => $message], 200)
                : back()->with('status', $message);
        }

        throw ValidationException::withMessages(['email' => [__($this->status)]]);
    }
}
