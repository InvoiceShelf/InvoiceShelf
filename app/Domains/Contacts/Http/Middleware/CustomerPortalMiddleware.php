<?php

namespace App\Domains\Contacts\Http\Middleware;

use App\Domains\Accounts\Models\Company;
use App\Domains\Contacts\Models\Customer;
use App\Support\CustomerSession;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-reads the portal switch on every authenticated portal request.
 *
 * It sits behind `auth:customer`, so a session already exists by the time it
 * runs; what it adds is revocation. Turning a contact's portal access off
 * ends their session on their very next call, not at their next sign-in.
 */
class CustomerPortalMiddleware
{
    /**
     * Let the request through only while portal access is still granted.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $portal = auth()->guard('customer');

        $customer = CustomerSession::customer();

        if ($customer?->enable_portal) {
            $this->holdToOwnCompany($request, $customer);

            return $next($request);
        }

        // Access was withdrawn or the password changed mid-session: tear the session down too, so the
        // SPA lands back on the login form instead of retrying.
        $portal->logout();

        return response('Unauthorized.', Response::HTTP_UNAUTHORIZED);
    }

    /**
     * The address names a company, and controllers read records through it. A
     * customer only gets answers under the address of the company they are a
     * customer of.
     */
    private function holdToOwnCompany(Request $request, Customer $customer): void
    {
        $named = $request->route('company');
        $slug = $named instanceof Company ? $named->slug : $named;
        $own = $customer->company;

        // The database may match a name in any case, so this does as well.
        abort_if($own === null || strcasecmp((string) $slug, $own->slug) !== 0, 404);

        $request->route()->setParameter('company', $own);
    }
}
