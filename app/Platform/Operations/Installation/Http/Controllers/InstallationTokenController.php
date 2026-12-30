<?php

namespace App\Platform\Operations\Installation\Http\Controllers;

use App\Platform\Http\Controller;
use Illuminate\Http\JsonResponse;

/**
 * Lets the wizard's first step find out whether the installation token is
 * right. The middleware on the route does the checking; whoever gets this far
 * has the right one.
 */
class InstallationTokenController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['success' => true]);
    }
}
