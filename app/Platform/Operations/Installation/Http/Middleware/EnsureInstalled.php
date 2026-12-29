<?php

namespace App\Platform\Operations\Installation\Http\Middleware;

use App\Platform\Operations\Installation\Application\InstallationState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the application proper out of reach until the setup wizard is done.
 *
 * The question "is this instance installed?" is answered against a database
 * that may not exist yet, so every failure mode -- no connection, no schema,
 * no settings row -- is read as "not installed" and sends the visitor to the
 * wizard rather than to a stack trace. The exception is an installation known
 * to be finished: its database is down, and it answers 503 until that is back.
 */
class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        return InstallationState::isCompleteOrRefuse()
            ? $next($request)
            : redirect('/installation');
    }
}
