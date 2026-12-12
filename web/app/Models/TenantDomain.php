<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['host'])]
final class TenantDomain extends Model
{
    use BelongsToTenant, HasUuids;

    protected static function booted(): void
    {
        self::saving(function (TenantDomain $domain): void {
            $domain->host = strtolower($domain->host);
        });
    }
}
