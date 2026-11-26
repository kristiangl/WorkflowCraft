<?php

namespace App\Actions\Fortify;

class PasswordRules
{
    /** Matches the setup wizard: at least 12 characters and no more than bcrypt's 72 bytes. */
    public static function rules(): array
    {
        return ['required', 'string', 'confirmed', 'min:12',
            fn ($attribute, $value, $fail) => strlen((string) $value) > 72 ? $fail('Use a password of at most 72 bytes.') : null];
    }
}
