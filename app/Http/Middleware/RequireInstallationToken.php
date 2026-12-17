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

class RequireInstallationToken
{
    public const TOKEN_PATH = 'app/installation-token';

    /**
     * The installation wizard mutates the server (database config, domain,
     * auto-login as the first super admin) while nobody is authenticated
     * yet, because profile_complete is not COMPLETED. Until it is, those
     * endpoints require the one-time setup token written to
     * storage/app/installation-token on first use: whoever can read that
     * file already has server access, an unauthenticated remote caller
     * does not. The token is deleted by FinishController; the file can
     * also be deleted by hand once installation completes.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($this->installationComplete()) {
            return $next($request);
        }

        $path = storage_path(self::TOKEN_PATH);

        if (! File::exists($path)) {
            File::ensureDirectoryExists(dirname($path));
            File::put($path, Str::random(48));
            @chmod($path, 0600);

            Log::warning('Generated the installation token at storage/app/installation-token. Enter it in the installer wizard (sent as the X-Installation-Token header). It is deleted when installation finishes.');
        }

        $expected = trim(File::get($path));
        $presented = (string) $request->header('X-Installation-Token', '');

        if (! hash_equals($expected, $presented)) {
            return response()->json([
                'message' => 'A valid installation token is required. Read storage/app/installation-token on the server and enter it in the installer.',
            ], 403);
        }

        return $next($request);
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
}
