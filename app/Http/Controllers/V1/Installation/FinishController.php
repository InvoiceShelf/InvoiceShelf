<?php

namespace App\Http\Controllers\V1\Installation;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FinishController extends Controller
{
    /**
     * Handle the incoming request.
     *
     * @return JsonResponse
     */
    public function __invoke(Request $request)
    {
        // The wizard calls this once the database is there, with half of its
        // steps still to come, so the installation token has to outlive it.
        return response()->json(['success' => true]);
    }
}
