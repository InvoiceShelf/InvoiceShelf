<?php

namespace App\Domains\Contacts\Http\Controllers\CustomerPortal\Auth;

use App\Platform\Http\Controller;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails as IssuesResetLinks;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

/**
 * Mails a portal contact a link for choosing a new password.
 *
 * The imported trait owns the flow: validate the address, ask a broker for a
 * link, branch on the outcome. Two things are swapped out below: the broker,
 * which has to be the customer one, and both replies, which are shaped for an
 * SPA instead of a redirect back to a Blade form.
 */
class ForgotPasswordController extends Controller
{
    use IssuesResetLinks;

    /**
     * Portal tokens are minted by the customer broker, never the user one.
     *
     * @return PasswordBroker
     */
    public function broker()
    {
        return Password::broker('customers');
    }

    /**
     * Answer the request, whether or not a link went out.
     *
     * @param  string  $response
     */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return response()->json([
            'message' => 'If this email address has an account, a password reset link is on its way.',
        ]);
    }

    /**
     * Answer the same when no link went out: a different reply would tell
     * anyone which addresses belong to a customer.
     *
     * @param  string  $response
     */
    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return $this->sendResetLinkResponse($request, $response);
    }
}
