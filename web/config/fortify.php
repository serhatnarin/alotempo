<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\SetLocale;
use Laravel\Fortify\Features;

/*
 * Sign-in for tenant users (rulebook 03). Every route runs after the tenant
 * is bound from the hostname, so credentials, reset tokens and two-factor
 * secrets are looked up inside that tenant only. There is no public
 * registration: tenant admins invite users.
 */
return [
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,
    'home' => '/dashboard',
    'prefix' => '',
    'domain' => null,
    'middleware' => ['web', IdentifyTenant::class, SetLocale::class, HandleInertiaRequests::class],
    'limiters' => [
        'login' => 'login',
        'two-factor' => 'two-factor',
        'passkeys' => 'passkeys',
    ],
    'views' => true,
    'passkeys' => [
        'relying_party_id' => parse_url((string) config('app.url'), PHP_URL_HOST),
        'allowed_origins' => [config('app.url')],
        'timeout' => 60000,
    ],
    'features' => array_values(array_filter([
        // Off where outbound e-mail is not configured yet (FEATURE_PASSWORD_RESET=0).
        (bool) env('FEATURE_PASSWORD_RESET', true) ? Features::resetPasswords() : null,
        Features::updatePasswords(),
        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]),
    ])),
];
