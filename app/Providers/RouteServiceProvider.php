<?php

namespace App\Providers;

use App\Models\Company;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/admin/dashboard';

    /**
     * The path to the "customer home" route for your application.
     *
     * This is used by Laravel authentication to redirect customers after login.
     *
     * @var string
     */
    public const CUSTOMER_HOME = '/customer/dashboard';

    /**
     * Define your route model bindings, pattern filters, etc.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60);
        });

        // The address a request comes from can be forged behind an open proxy
        // setting, so the account itself is limited as well.
        RateLimiter::for('login', function (Request $request) {
            $company = $request->route('company');
            $portal = $company instanceof Company ? $company->slug : ($company ?? 'staff');
            // The field this route signs in with, and no other: a second one
            // would buy a fresh allowance with every value it is given.
            $field = $request->is('api/v1/auth/login') ? 'username' : 'email';
            $account = $portal.'|'.Str::transliterate(Str::lower((string) $request->string($field)));

            return [
                Limit::perMinute(10)->by('login|'.$account.'|'.$request->ip()),
                Limit::perMinute(30)->by('login|'.$account),
            ];
        });
    }
}
