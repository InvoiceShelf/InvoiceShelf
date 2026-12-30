<?php

namespace App\Http\Controllers\V1\Installation;

use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireInstallationToken;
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
