<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'middleware' => ['web'],
    'username' => 'email',
    'home' => '/',
    'redirects' => ['logout' => '/login', 'password-confirmation' => '/account/security'],
    'limiters' => ['login' => 'login', 'two-factor' => 'two-factor', 'passkeys' => 'passkeys'],
    'passkeys' => [
        'relying_party_id' => parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST),
        'allowed_origins' => [rtrim((string) env('APP_URL', 'http://localhost'), '/')],
        'user_handle_secret' => env('APP_KEY'),
        'timeout' => 60000,
    ],
    'features' => [
        Features::resetPasswords(),
        Features::updateProfileInformation(),
        Features::updatePasswords(),
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
        Features::passkeys(['confirmPassword' => true]),
    ],
];
