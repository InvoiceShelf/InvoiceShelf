<?php

namespace App\Http\Controllers\V1\Installation;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireInstallationToken;
use App\Models\Setting;
use App\Space\InstallUtils;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;

class OnboardingWizardController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * @return JsonResponse
     */
    public function getStep(Request $request)
    {
        if (! InstallUtils::isDbCreated()) {
            return response()->json([
                'profile_complete' => 0,
                'profile_language' => 'en',
            ]);
        }

        return response()->json([
            'profile_complete' => Setting::getSetting('profile_complete'),
            'profile_language' => Setting::getSetting('profile_language'),
        ]);
    }

    public function updateStep(Request $request)
    {
        $setting = Setting::getSetting('profile_complete');

        if ($setting === 'COMPLETED') {
            return response()->json([
                'profile_complete' => $setting,
            ]);
        }

        Setting::setSetting('profile_complete', $request->profile_complete);

        if ($request->profile_complete === 'COMPLETED') {
            File::delete(storage_path(RequireInstallationToken::TOKEN_PATH));
        }

        return response()->json([
            'profile_complete' => Setting::getSetting('profile_complete'),
        ]);
    }

    public function saveLanguage(Request $request)
    {
        Setting::setSetting('profile_language', $request->profile_language);

        return response()->json([
            'profile_language' => Setting::getSetting('profile_language'),
        ]);
    }
}
