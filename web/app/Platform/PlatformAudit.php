<?php

declare(strict_types=1);

namespace App\Platform;

use App\Audit\ActorType;
use App\Audit\AuditLog;
use App\Models\PlatformAuditEvent;
use App\Models\PlatformStaff;
use App\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Records platform console actions (ADR-0048) in the platform audit log
 * and, when the action concerns a tenant, also in that tenant's own audit
 * log with the staff member as actor, so tenants see platform access.
 * Context never holds secrets, codes or e-mail addresses.
 */
final readonly class PlatformAudit
{
    public function __construct(
        private Request $request,
        private TenantContext $tenants,
        private AuditLog $tenantAudit,
    ) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        ?PlatformStaff $staff,
        ?string $tenantId = null,
        ?Model $target = null,
        array $context = [],
    ): PlatformAuditEvent {
        $userAgent = $this->request->userAgent();
        $requestId = Context::get('request_id');

        $event = new PlatformAuditEvent;
        $event->fill([
            'staff_id' => $staff?->id,
            'action' => $action,
            'tenant_id' => $tenantId,
            'target_type' => $target !== null ? Str::snake(class_basename($target)) : null,
            'target_id' => $target?->getKey() !== null ? (string) $target->getKey() : null,
            'ip' => $this->request->ip(),
            'user_agent' => $userAgent !== null ? Str::limit($userAgent, 509) : null,
            'request_id' => is_string($requestId) ? $requestId : null,
            'context' => $context,
        ]);
        $event->save();

        if ($tenantId !== null) {
            $this->tenants->run($tenantId, fn () => $this->tenantAudit->record(
                $action,
                $target,
                $context,
                $staff !== null ? ActorType::PlatformStaff : ActorType::System,
                $staff?->id,
            ));
        }

        return $event;
    }
}
