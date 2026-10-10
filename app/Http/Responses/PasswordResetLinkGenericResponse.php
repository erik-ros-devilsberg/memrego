<?php

namespace App\Http\Responses;

use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/**
 * Non-enumeration guard for the "email me a reset link" endpoint.
 *
 * Fortify's default failure response throws a validation error ("we can't find
 * a user with that email"), which reveals whether an address has an account.
 * We override it so an unknown or unresettable address gets the *exact same*
 * confirmation as a valid one — the form cannot be used to enumerate accounts.
 */
class PasswordResetLinkGenericResponse implements FailedPasswordResetLinkRequestResponse
{
    public function toResponse($request)
    {
        // Identical to Fortify's success response (same JSON shape and text), so
        // the answer never tells whether the address has an account.
        return $request->wantsJson()
            ? response()->json(['message' => trans(Password::RESET_LINK_SENT)])
            : back()->with('status', trans(Password::RESET_LINK_SENT));
    }
}
