<?php

namespace App\Support\Urls;

/**
 * Links that leave the application, in an email above all.
 *
 * url() and route() answer with the host the current request named, and the
 * request that triggers an email is often not the reader's own: anyone can ask
 * for somebody else's password reset with a Host header of their choosing.
 * These links are built from APP_URL, which only the installation can set.
 */
class AppUrl
{
    public static function to(string $path = ''): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    public static function route(string $name, array $parameters = []): string
    {
        return self::to(route($name, $parameters, false));
    }
}
