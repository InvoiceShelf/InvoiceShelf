<?php

namespace App\Domains\Contacts\Http\Controllers\CustomerPortal\Auth;

use App\Domains\Accounts\Models\Company;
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
     * Confirm that the link reached the mailer.
     *
     * The broker's own status string is echoed back alongside the message.
     *
     * @param  string  $response
     */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        return response()->json([
            'message' => 'Password reset email sent.',
            'data' => $response,
        ]);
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

    /**
     * The customer of the company whose portal the form belongs to.
     */
    protected function credentials(Request $request)
    {
        return $request->only('email') + ['company_id' => Company::idsForPortal($request->route('company'))];
    }
}
