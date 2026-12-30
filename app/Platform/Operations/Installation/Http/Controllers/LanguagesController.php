<?php

namespace App\Platform\Operations\Installation\Http\Controllers;

use App\Platform\Http\Controller;
use App\Platform\Operations\Installation\Http\Middleware\RequireInstallationToken;
use Illuminate\Http\JsonResponse;

class LanguagesController extends Controller
{
    /**
     * Display the languages page.
     *
     * @return JsonResponse
     */
    public function languages()
    {
        // The first thing the wizard asks for, and the page that asks for the
        // token: by the time somebody looks for the file, it must be there.
        RequireInstallationToken::token();

        return response()->json([
            'languages' => config('invoiceshelf.languages'),
        ]);
    }
}
