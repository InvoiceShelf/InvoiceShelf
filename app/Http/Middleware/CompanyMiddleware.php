<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

class CompanyMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (Schema::hasTable('user_company')) {
            $user = $request->user();

            // The header is what every query below is filtered by, so what
            // leaves here is always a company this user belongs to.
            $company = $user->companies()->whereKey((int) $request->header('company'))->first()
                ?? $user->companies()->first();

            abort_if($company === null, 403, 'You do not belong to any company.');

            $request->headers->set('company', (string) $company->id);
        }

        return $next($request);
    }
}
