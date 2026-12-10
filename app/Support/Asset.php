<?php

namespace App\Support;

/**
 * URLs for files in public/ with a fingerprint of their contents, so browsers fetch the new copy as soon as an update
 * changes a stylesheet or script instead of reusing a cached one.
 */
final class Asset
{
    /** @var array<string, string> */
    private static array $versions = [];

    public static function url(string $path): string
    {
        self::$versions[$path] ??= (function () use ($path): string {
            $file = public_path($path);

            return is_file($file) ? substr((string) md5_file($file), 0, 12) : '';
        })();

        return asset($path).(self::$versions[$path] !== '' ? '?v='.self::$versions[$path] : '');
    }
}
