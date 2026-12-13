<?php

declare(strict_types=1);

/*
 * Platform administration console (ADR-0048). The console is off unless its
 * host and the Identity Center SAML application are configured; values come
 * from the environment's platform parameters, never from code.
 */
return [
    'console' => [
        'host' => env('PLATFORM_ADMIN_HOST'),
        // Staff sessions: idle and absolute limits in minutes.
        'idle_minutes' => 30,
        'absolute_minutes' => 480,
    ],

    'saml' => [
        'idp' => [
            'entity_id' => env('PLATFORM_SAML_IDP_ENTITY_ID'),
            'sso_url' => env('PLATFORM_SAML_IDP_SSO_URL'),
            // Base64 body of the Identity Center signing certificate (no PEM armour).
            'certificate' => env('PLATFORM_SAML_IDP_CERTIFICATE'),
        ],
    ],
];
