<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Space\InstallUtils;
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
 * storage/app/installation-token when the wizard opens: whoever can read that file
 * already has server access, an unauthenticated remote caller does not.
 * The token is deleted when installation completes, not at the wizard's
 * "finish" call, which comes right after the database step; from then on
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
        if ($this->installationComplete()) {
            return $next($request);
        }

        $expected = self::token();

        if ($expected === null) {
            return response()->json([
                'message' => 'The installation token cannot be written to or read from storage/app/installation-token. Give the web server write access to storage/app and try again.',
            ], 503);
        }

        $presented = (string) $request->header(self::HEADER, '');

        if (! hash_equals($expected, $presented)) {
            return $this->forbidden();
        }

        return $next($request);
    }

    /**
     * The token on disk, written the first time anybody asks for it. Null when
     * the file cannot be written or read -- the gate fails closed rather than
     * letting the wizard through ungated.
     */
    public static function token(): ?string
    {
        $path = storage_path(self::TOKEN_PATH);

        try {
            File::ensureDirectoryExists(dirname($path));

            // Only one request gets to create it, and only its owner to read it.
            if ($file = @fopen($path, 'x')) {
                @chmod($path, 0600);
                fwrite($file, Str::random(48));
                fclose($file);

                Log::warning('Generated the installation token at storage/app/installation-token. Enter it in the installer wizard (the Installation token field on the language step). It is deleted when installation finishes.');
            }

            $token = trim(File::get($path));

            return $token !== '' ? $token : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function installationComplete(): bool
    {
        if (! InstallUtils::isDbCreated()) {
            return false;
        }

        try {
            return Setting::getSetting('profile_complete') === 'COMPLETED';
        } catch (\Exception) {
            return false;
        }
    }

    private function forbidden(): Response
    {
        return response()->json([
            'message' => 'A valid installation token is required. Read storage/app/installation-token on the server and enter it in the installer.',
        ], 403);
    }
}
