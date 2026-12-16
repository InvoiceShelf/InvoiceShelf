<?php

namespace App\Platform\Operations\Installation\Http\Middleware;

use App\Platform\Operations\Installation\Application\InstallationState;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The installation wizard mutates the server (database config with an
 * optional wipe, the served domain, wizard progress, and a sign-in that
 * hands out a wizard-ability token for the first super admin) while nobody
 * is authenticated yet, because installation is not COMPLETED. Until it
 * is, those endpoints require the one-time setup token written to
 * storage/app/installation-token on first use: whoever can read that file
 * already has server access, an unauthenticated remote caller does not.
 * The token is deleted by FinishController; once installation completes
 * the gate no longer applies (and the wizard routes redirect away).
 *
 * Read-only preflight endpoints (languages, requirements, permissions,
 * database defaults, wizard-step reads) are not gated.
 */
class RequireInstallationToken
{
    public const TOKEN_PATH = 'app/installation-token';

    public const HEADER = 'X-Installation-Token';

    public function handle(Request $request, Closure $next): Response
    {
        if (InstallationState::isComplete()) {
            return $next($request);
        }

        $expected = $this->expectedToken();

        if ($expected === null) {
            return $this->forbidden();
        }

        $presented = (string) $request->header(self::HEADER, '');

        if (! hash_equals($expected, $presented)) {
            return $this->forbidden();
        }

        return $next($request);
    }

    /**
     * The token on disk, generated on first use. Null when the file cannot
     * be written or read -- the gate fails closed rather than letting the
     * wizard through ungated.
     */
    private function expectedToken(): ?string
    {
        $path = storage_path(self::TOKEN_PATH);

        try {
            if (! File::exists($path)) {
                File::ensureDirectoryExists(dirname($path));
                File::put($path, Str::random(48));
                @chmod($path, 0600);

                Log::warning('Generated the installation token at storage/app/installation-token. Enter it in the installer wizard (the Installation token field on the language step). It is deleted when installation finishes.');
            }

            $token = trim(File::get($path));

            return $token !== '' ? $token : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function forbidden(): Response
    {
        return response()->json([
            'message' => 'A valid installation token is required. Read storage/app/installation-token on the server and enter it in the installer.',
        ], 403);
    }
}
