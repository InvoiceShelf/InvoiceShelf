<?php

namespace App\Domains\Accounts\Http\Controllers\Auth;

use App\Platform\Http\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails as IssuesResetLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * Mails a staff account a link for choosing a new password.
 *
 * The imported trait drives the whole flow: validate the address, ask a
 * broker for a link, branch on what the broker says. Only the two replies are
 * swapped out below, because the admin SPA expects JSON rather than a redirect
 * back to a Blade form. The broker is left alone, so links are minted by the
 * default `users` broker against the staff table.
 *
 * Request volume is capped at the route, not here: the endpoint is registered
 * behind a ten-per-two-minutes throttle.
 */
class ForgotPasswordController extends Controller
{
    use IssuesResetLinks;

    /**
     * Confirm that a link reached the mailer.
     *
     * The broker's own status key rides along in `data`, which is what the
     * SPA logs when a send is investigated after the fact.
     *
     * @param  string  $response
     */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return response()->json(['message' => 'Password reset email sent.', 'data' => $response]);
    }

    /**
     * No link went out.
     *
     * @param  string  $response
     */
    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        // The same answer whether or not the address has an account, so the
        // form cannot be used to find out which addresses do.
        return $this->sendResetLinkResponse($request, Password::RESET_LINK_SENT);
    }
}
