<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Global settings the general settings endpoint leaves alone.
 *
 * Mail and PDF settings hold credentials and server addresses, and have
 * endpoints of their own that check what is saved. The rest is the
 * application's own record of its installation: writing it could, for one,
 * open the setup wizard again.
 */
class ReservedSettings
{
    private const PATTERNS = [
        'mail_*',
        'from_mail',
        'from_name',
        'pdf_*',
        'gotenberg_*',
        'profile_*',
        'version',
    ];

    public static function includes(string $key): bool
    {
        // The settings table is matched without regard to case, accents or
        // trailing spaces on MySQL, so only a plainly written key is weighed.
        return preg_match('/^[a-z0-9_.\-]+$/D', $key) !== 1 || Str::is(self::PATTERNS, $key);
    }
}
