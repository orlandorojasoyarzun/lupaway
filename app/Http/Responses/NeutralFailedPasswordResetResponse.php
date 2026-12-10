<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;

/**
 * Answers every failed password reset with the message of an invalid link.
 *
 * Anybody can send the reset form with any token and any email. Saying "no such user" for an email
 * without an account, and "invalid token" for one with it, would let them find out which emails have an
 * account, the same leak that NeutralPasswordResetLinkResponse closes when a link is requested.
 */
class NeutralFailedPasswordResetResponse implements FailedPasswordResetResponse
{
    public function __construct(protected string $status) {}

    public function toResponse($request)
    {
        $message = trans(Password::INVALID_TOKEN);

        if ($request->wantsJson()) {
            throw ValidationException::withMessages(['email' => [$message]]);
        }

        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => $message]);
    }
}
