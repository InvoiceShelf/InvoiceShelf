<?php

namespace App\Domains\Accounts\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides which company the rest of the request runs against.
 *
 * The caller names a workspace in the `company` header. A header that names
 * nothing the caller belongs to is not an error here: it is quietly overwritten
 * with the first company on the caller's membership list, so everything
 * downstream may read the header without vetting it again. A caller who belongs
 * to no company loses the header and only reaches their own account. Two
 * situations skip all of it -- an install whose membership table has not been
 * created yet, and the platform administrator arriving with no header at all
 * (admin mode).
 */
class CompanyMiddleware
{
    /**
     * What somebody without a company still needs: who they are, their own
     * account, and the invitation that may give them one.
     */
    private const OPEN_WITHOUT_A_COMPANY = [
        'api/v1/bootstrap',
        'api/v1/me',
        'api/v1/me/*',
        'api/v1/auth/*',
        'api/v1/invitations/*',
        'api/v1/companies',
        'api/v1/notifications',
        'api/v1/notifications/*',
        'api/v1/announcements/*',
        'api/v1/mcp/connections',
        'api/v1/mcp/connections/*',
        'api/v1/mcp/server',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Schema::hasTable('user_company')) {
            return $next($request);
        }

        $actor = $request->user();

        if ($actor === null) {
            return $next($request);
        }

        $requested = $request->header('company');

        // No header is how a platform administrator's administration mode
        // announces itself.
        if ($actor->isSuperAdmin() && ! $requested) {
            return $next($request);
        }

        $company = is_string($requested) && ctype_digit($requested) && $actor->hasCompany((int) $requested)
            ? (int) $requested
            : $actor->companies()->first()?->id;

        if ($company !== null) {
            $request->headers->set('company', (string) $company);

            return $next($request);
        }

        // Everything further on trusts this header to name one of the caller's
        // own companies, so one that could not be checked must not get through.
        $request->headers->remove('company');

        abort_unless($actor->isSuperAdmin() || $request->is(self::OPEN_WITHOUT_A_COMPANY), 403, 'You do not belong to a company.');

        return $next($request);
    }
}
