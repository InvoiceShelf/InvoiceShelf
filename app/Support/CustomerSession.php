<?php

namespace App\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;

/**
 * The customer signed in to the portal, for as long as the password the
 * session was opened with is still theirs. Sanctum does this for staff only.
 */
final class CustomerSession
{
    private const KEY = 'password_hash_customer';

    public static function customer(): ?Authenticatable
    {
        $guard = Auth::guard('customer');
        $customer = $guard->user();

        if ($customer === null || ! request()->hasSession()) {
            return $customer;
        }

        $openedWith = request()->session()->get(self::KEY);

        if ($openedWith === null) {
            self::remember($customer);
        } elseif (! hash_equals($openedWith, self::hash($customer))) {
            $guard->logoutCurrentDevice();
            request()->session()->forget(self::KEY);

            return null;
        }

        return $customer;
    }

    /**
     * The session carries on under the password the customer has now.
     */
    public static function remember(Authenticatable $customer): void
    {
        if (request()->hasSession()) {
            request()->session()->put(self::KEY, self::hash($customer));
        }
    }

    private static function hash(Authenticatable $customer): string
    {
        return Auth::guard('customer')->hashPasswordForCookie((string) $customer->getAuthPassword());
    }
}
