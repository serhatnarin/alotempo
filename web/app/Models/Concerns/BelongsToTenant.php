<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Second isolation layer for tenant models: scopes queries to the bound
 * tenant and stamps tenant_id on create. Row-level security in PostgreSQL
 * is the first layer and holds even when this scope is removed.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = app(TenantContext::class)->id();
            $column = $builder->getModel()->qualifyColumn('tenant_id');
            $tenantId === null
                ? $builder->whereRaw('false')
                : $builder->where($column, $tenantId);
        });

        static::creating(function (Model $model): void {
            $model->setAttribute('tenant_id', $model->getAttribute('tenant_id') ?? app(TenantContext::class)->requireId());
        });
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
