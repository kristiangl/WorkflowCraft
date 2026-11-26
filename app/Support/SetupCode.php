<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * A one-time code written to the private application directory. Only someone with access to the
 * hosting account can read it, so the first visitor to a fresh site cannot claim the administrator account.
 */
class SetupCode
{
    public const RELATIVE_PATH = 'storage/app/private/setup-code.txt';

    public static function required(): bool
    {
        return ! app()->environment('local');
    }

    public static function path(): string
    {
        return base_path(self::RELATIVE_PATH);
    }

    public static function ensure(): void
    {
        if (! self::required() || is_file(self::path())) {
            return;
        }

        if (! is_dir(dirname(self::path()))) {
            mkdir(dirname(self::path()), 0700, true);
        }
        $code = implode('-', str_split(Str::upper(Str::random(16)), 4));
        file_put_contents(self::path(), $code.PHP_EOL, LOCK_EX);
        @chmod(self::path(), 0600);
    }

    public static function matches(?string $input): bool
    {
        if (! self::required()) {
            return true;
        }

        $code = is_file(self::path()) ? trim((string) file_get_contents(self::path())) : '';
        $normalise = fn (string $value) => preg_replace('/[^A-Z0-9]/', '', Str::upper($value));

        return $code !== '' && hash_equals($normalise($code), $normalise((string) $input));
    }

    public static function forget(): void
    {
        if (is_file(self::path())) {
            @unlink(self::path());
        }
    }
}
