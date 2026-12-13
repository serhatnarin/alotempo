<?php

declare(strict_types=1);

namespace App\Invitations;

use App\Models\Tenant;
use App\Models\TenantDomain;

/** The sign-up link on the tenant's own hostname (ADR-0039). */
final class InvitationUrl
{
    public static function for(Tenant $tenant, string $token): string
    {
        /** @var TenantDomain $domain */
        $domain = $tenant->domains()->orderBy('created_at')->orderBy('id')->firstOrFail();
        $scheme = parse_url((string) config('app.url'), PHP_URL_SCHEME) ?: 'https';

        return "{$scheme}://{$domain->host}/invitations/{$token}";
    }
}
