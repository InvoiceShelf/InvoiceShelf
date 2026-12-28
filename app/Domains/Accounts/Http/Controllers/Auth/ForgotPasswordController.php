<?php

namespace App\Domains\Accounts\Http\Controllers\Auth;

use App\Platform\Http\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails as IssuesResetLinks;
use Illuminate\Http\Request;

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
     * The one reply, whether or not a link went out.
     */
    private const REPLY = 'If this email address has an account, a password reset link is on its way.';

    /**
     * Answer the request.
     *
     * @param  string  $response
     */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return response()->json(['message' => self::REPLY]);
    }

    /**
     * Answer the same when no link went out: a different reply would tell
     * anyone which addresses have an account.
     *
     * @param  string  $response
     */
    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return $this->sendResetLinkResponse($request, $response);
    }
}
