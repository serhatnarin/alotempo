<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tenant's phone number in E.164 (ADR-0042). The carrier route set is
 * platform routing data and is never shown to tenants.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $e164
 * @property int $carrier_route_set
 * @property string|null $inbound_queue_id
 * @property bool $is_default_caller_id
 */
final class PhoneNumber extends Model
{
    use BelongsToTenant, HasUuids;

    /** @var list<string> */
    protected $fillable = ['e164', 'carrier_route_set', 'inbound_queue_id', 'is_default_caller_id'];

    /** @var list<string> */
    protected $hidden = ['carrier_route_set'];

    /** @return BelongsTo<CallQueue, $this> */
    public function inboundQueue(): BelongsTo
    {
        return $this->belongsTo(CallQueue::class, 'inbound_queue_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['carrier_route_set' => 'integer', 'is_default_caller_id' => 'boolean'];
    }
}
