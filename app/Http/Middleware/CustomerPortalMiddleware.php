<?php

namespace App\Http\Middleware;

use App\Models\Company;
use App\Support\CustomerSession;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class CustomerPortalMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (\Illuminate\Http\Response|RedirectResponse)  $next
     * @return \Illuminate\Http\Response|RedirectResponse
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = CustomerSession::customer();

        if ($user === null || ! $user->enable_portal) {
            Auth::guard('customer')->logout();

            return response('Unauthorized.', 401);
        }

        // The address names a company, and everything below it answers for
        // that company: it has to be the customer's own.
        $company = $request->route('company');

        if ($company !== null) {
            $slug = $company instanceof Company ? $company->slug : $company;

            // The database may match a name in any case, so this does as well.
            abort_unless($user->company !== null && strcasecmp((string) $slug, $user->company->slug) === 0, 404);

            $request->route()->setParameter('company', $user->company);
        }

        return $next($request);
    }
}
