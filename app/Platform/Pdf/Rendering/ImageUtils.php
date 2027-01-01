<?php

namespace App\Platform\Pdf\Rendering;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class ImageUtils
{
    /**
     * Convert local path to Base64 encoded data source
     *
     * @return string
     */
    public static function toBase64Src($path)
    {
        // Company::logo_path is a URL when the default file disk is not a system disk
        if (is_string($path) && (preg_match('#^https?://#i', $path) || str_starts_with($path, self::publicDiskUrlPath()))) {
            $path = self::publicDiskPath($path);

            if (! $path || ! File::isFile($path)) {
                return '';
            }
        }

        return sprintf('data:%s;base64,%s', File::mimeType($path), base64_encode(File::get($path)));
    }

    /**
     * The logo collection lives on the public disk, so a logo URL such as
     * https://example.com/storage/5/logo.png maps back to a file there.
     */
    private static function publicDiskUrlPath(): string
    {
        return rtrim((string) parse_url((string) Storage::disk('public')->url(''), PHP_URL_PATH), '/').'/';
    }

    private static function publicDiskPath(string $url): ?string
    {
        if (str_contains($url, '\\') || ! self::isOwnHost(parse_url($url, PHP_URL_HOST))) {
            return null;
        }

        $urlPath = rawurldecode((string) parse_url($url, PHP_URL_PATH));
        $storageUrlPath = self::publicDiskUrlPath();

        if ($storageUrlPath === '/' || ! str_starts_with($urlPath, $storageUrlPath)) {
            return null;
        }

        $relative = substr($urlPath, strlen($storageUrlPath));

        if ($relative === '' || in_array('..', explode('/', $relative), true)) {
            return null;
        }

        $root = realpath(Storage::disk('public')->path(''));
        $file = realpath(Storage::disk('public')->path($relative));

        if ($root === false || $file === false || ! str_starts_with($file, rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $file;
    }

    /**
     * A relative URL has no host; an absolute one must point at this app or the public disk.
     */
    private static function isOwnHost(?string $host): bool
    {
        if ($host === null || $host === '') {
            return true;
        }

        $hosts = array_filter([
            parse_url((string) Storage::disk('public')->url(''), PHP_URL_HOST),
            parse_url((string) config('app.url'), PHP_URL_HOST),
            parse_url(url('/'), PHP_URL_HOST),
        ]);

        return in_array(strtolower($host), array_map('strtolower', $hosts), true);
    }
}
