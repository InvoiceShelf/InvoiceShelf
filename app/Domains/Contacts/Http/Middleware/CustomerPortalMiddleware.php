<?php

namespace App\Domains\Contacts\Http\Middleware;

use App\Domains\Accounts\Models\Company;
use App\Domains\Contacts\Models\Customer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Re-reads the portal switch on every authenticated portal request.
 *
 * It sits behind `auth:customer`, so a session already exists by the time it
 * runs; what it adds is revocation. Turning a contact's portal access off
 * ends their session on their very next call, not at their next sign-in. It
 * also keeps a contact of one company out of another company's portal.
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
        $company = $request->route('company');

        // The portal in the address has to be the contact's own. Their session
        // stays: it is still good in the portal they signed in to.
        if ($company !== null && ! $this->belongsTo($portal->user(), $company)) {
            return response('Unauthorized.', Response::HTTP_UNAUTHORIZED);
        }

        if ($portal->user()->enable_portal) {
            return $next($request);
        }

        // Access was withdrawn mid-session: tear the session down too, so the
        // SPA lands back on the login form instead of retrying.
        $portal->logout();

        return response('Unauthorized.', Response::HTTP_UNAUTHORIZED);
    }

    /**
     * The route parameter is the company, or its slug when bindings have not
     * been substituted yet.
     */
    private function belongsTo(Customer $contact, Company|string $company): bool
    {
        return $company instanceof Company
            ? (int) $contact->company_id === (int) $company->id
            : $contact->company?->slug === $company;
    }
}
