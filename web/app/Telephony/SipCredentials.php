<?php

declare(strict_types=1);

namespace App\Telephony;

use App\Models\User;
use Carbon\CarbonImmutable;
use RuntimeException;

/**
 * Issues expiring SIP credentials for an agent's browser (ADR-0041).
 *
 * Username "<unix expiry>:<user id>", password
 * base64(HMAC-SHA256(secret, username)): the format Kamailio's
 * auth_ephemeral verifies (username_format 1, sha_algorithm 1). The edge
 * also checks that the SIP identity is the credential's user, so a
 * credential cannot register or call as anyone else.
 */
final readonly class SipCredentials
{
    private const int MINIMUM_SECRET_LENGTH = 32;

    public function __construct(
        private ?string $secret,
        private ?string $domain,
        private ?string $websocketUrl,
        private int $lifetimeSeconds,
    ) {}

    public function available(): bool
    {
        return is_string($this->secret) && strlen($this->secret) >= self::MINIMUM_SECRET_LENGTH
            && is_string($this->domain) && $this->domain !== ''
            && is_string($this->websocketUrl) && str_starts_with($this->websocketUrl, 'wss://')
            && $this->lifetimeSeconds >= 300 && $this->lifetimeSeconds <= 43200;
    }

    public function issue(User $user, CarbonImmutable $now): IssuedSipCredentials
    {
        if (! $this->available()) {
            throw new RuntimeException('Browser calling is not configured.');
        }

        $expiresAt = $now->addSeconds($this->lifetimeSeconds);
        $username = $expiresAt->getTimestamp().':'.$user->id;

        return new IssuedSipCredentials(
            username: $username,
            password: self::sign((string) $this->secret, $username),
            identity: 'sip:'.$user->id.'@'.$this->domain,
            websocketUrl: (string) $this->websocketUrl,
            expiresAt: $expiresAt,
        );
    }

    public static function sign(string $secret, string $username): string
    {
        return base64_encode(hash_hmac('sha256', $username, $secret, true));
    }
}
