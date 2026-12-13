<?php

declare(strict_types=1);

namespace App\Telephony;

use Carbon\CarbonImmutable;

final readonly class IssuedSipCredentials
{
    public function __construct(
        public string $username,
        public string $password,
        public string $identity,
        public string $websocketUrl,
        public CarbonImmutable $expiresAt,
    ) {}
}
