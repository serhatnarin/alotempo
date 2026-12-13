<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One destination prefix a tenant may dial out to (rulebook 03 toll-fraud
 * control, ADR-0042). No prefixes means no outbound calls.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $prefix
 */
final class OutboundDialPrefix extends Model
{
    use BelongsToTenant, HasUuids;

    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['prefix'];
}
