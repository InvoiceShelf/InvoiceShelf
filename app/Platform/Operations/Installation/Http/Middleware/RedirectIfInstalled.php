<?php

namespace App\Platform\Operations\Installation\Http\Middleware;

use App\Platform\Operations\Installation\Application\InstallationState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The mirror image of the installed gate, guarding the wizard itself: once the
 * instance is live nobody gets to walk through setup a second time, not even
 * while its database is down.
 */
class RedirectIfInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (InstallationState::isCompleteOrRefuse()) {
            return redirect('login');
        }

        return $next($request);
    }
}
