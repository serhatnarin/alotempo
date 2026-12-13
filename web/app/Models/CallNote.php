<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agent's wrap-up note on a call (ADR-0044). The body is encrypted by
 * the application before it is stored and is never logged.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $call_record_id
 * @property string $user_id
 * @property string $body
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class CallNote extends Model
{
    use BelongsToTenant, HasUuids;

    public const int MAX_LENGTH = 4000;

    /** How long after the call ends its agent may still write the note. */
    public const int EDITABLE_HOURS = 24;

    /** @var list<string> */
    protected $fillable = ['call_record_id', 'user_id', 'body'];

    /** @var list<string> */
    protected $hidden = ['body'];

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
