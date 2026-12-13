<?php

declare(strict_types=1);

namespace App\Platform\Saml;

/** The person Identity Center signed in: opaque user id and display name. */
final readonly class SamlIdentity
{
    public function __construct(
        public string $userId,
        public ?string $displayName,
    ) {}
}
