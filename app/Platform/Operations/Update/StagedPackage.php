<?php

namespace App\Platform\Operations\Update;

/**
 * Where an update or a module waits between the steps that install it.
 *
 * Each step hands the browser the path the next one needs, so the path comes
 * back as request input. It only ever names a directory this application made
 * under storage/app, and nothing else is unpacked or copied over the code.
 */
class StagedPackage
{
    /**
     * A downloaded or uploaded archive.
     */
    public static function archive(mixed $path): string
    {
        return self::resolve($path, '~^temp-[0-9a-f]{32}/[A-Za-z0-9_-]+\.zip$~');
    }

    /**
     * The directory an archive was unpacked into.
     */
    public static function directory(mixed $path): string
    {
        return self::resolve($path, '~^temp2-[0-9a-f]{32}$~');
    }

    private static function resolve(mixed $path, string $pattern): string
    {
        $base = storage_path('app').'/';
        $relative = is_string($path) && str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;

        abort_unless(is_string($relative) && preg_match($pattern.'D', $relative) === 1, 422, 'This is not a package that was downloaded here.');

        return $base.$relative;
    }
}
