<?php

namespace App\Platform\Operations\Installation\Http\Controllers;

use App\Platform\Http\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The wizard's closing step. Nothing is persisted here — completion state is
 * tracked through the wizard-step endpoint — so acknowledging is all there is
 * to do.
 */
class FinishController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // The wizard calls this once the database is there, with half of its
        // steps still to come, so the installation token has to outlive it.
        return response()->json(['success' => true]);
    }
}
