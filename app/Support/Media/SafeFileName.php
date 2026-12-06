<?php

namespace App\Support\Media;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * The name an upload is stored under, made from the name the client sent.
 *
 * Only the last extension survives, lowercased, and the rest becomes a slug
 * without dots. Uploads are served from the public disk under this name, and
 * a name such as `shell.php.jpg` would otherwise reach a web server that runs
 * any file with `.php` anywhere in its name.
 *
 * A browser opens some extensions as a page or a script from the app's own
 * origin (`evil.html` holding an image header and a `<script>`), so those are
 * never kept: such a file is stored as `.bin` and downloads instead.
 */
final class SafeFileName
{
    private const ACTIVE_EXTENSIONS = [
        'htm', 'html', 'xht', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'xsl', 'xslt',
        'js', 'mjs', 'cjs', 'css', 'swf', 'php', 'phtml', 'phar', 'htaccess',
    ];

    /**
     * The stored name of a multipart upload: the client's name for the base,
     * and the extension of what the bytes actually are, which validation has
     * already held to the accepted types. The client's own extension is never
     * trusted, since content checks pass `evil.html` that starts like a GIF.
     */
    public static function forUpload(UploadedFile $file): string
    {
        $base = (string) pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $extension = (string) ($file->guessExtension() ?? 'bin');

        return self::from(($base === '' ? 'file' : $base).'.'.$extension);
    }

    public static function from(string $name): string
    {
        $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
        $base = Str::slug(str_replace('.', ' ', (string) pathinfo($name, PATHINFO_FILENAME)));

        if ($base === '') {
            $base = 'file';
        }

        $extension = preg_replace('/[^a-z0-9]/', '', $extension);

        if (in_array($extension, self::ACTIVE_EXTENSIONS, true) || str_starts_with($extension, 'php')) {
            $extension = 'bin';
        }

        return $extension === '' ? $base : $base.'.'.$extension;
    }
}
