<?php

declare(strict_types=1);

/*
 * Browser calling (ADR-0041). Agents get short-lived SIP credentials that
 * the edge nodes verify with HMAC-SHA256; no SIP password is stored.
 * The secret comes from Secrets Manager; without it browser calling is
 * unavailable rather than insecure.
 */
return [
    'sip' => [
        'secret' => env('SIP_EPHEMERAL_SECRET'),
        'domain' => env('SIP_DOMAIN'),
        'websocket_url' => env('SIP_WEBSOCKET_URL'),
        // Covers one shift; the agent desktop renews before expiry.
        'lifetime_seconds' => (int) env('SIP_CREDENTIAL_LIFETIME_SECONDS', 28800),
    ],
];
