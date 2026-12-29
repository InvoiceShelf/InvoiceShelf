<?php

namespace App\Support\Urls;

/**
 * The app's own address as configured, for links that must not follow the
 * request.
 *
 * url() builds on the Host (or a trusted proxy's X-Forwarded-Host) of the
 * request at hand. Anyone can request a password reset for someone else and
 * choose that header, so a reset link built with it would mail the victim a
 * link that hands their token to the sender.
 */
final class AppUrl
{
    public static function to(string $path): string
    {
        $base = rtrim(trim((string) config('app.url')), '/');

        return $base === '' ? url($path) : $base.'/'.ltrim($path, '/');
    }
}
