<?php

declare(strict_types=1);

namespace App\Audit;

use App\Models\AuditEvent;
use App\Tenancy\TenantContext;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/**
 * Records security-relevant actions in the tenant's audit log (rulebook 03,
 * ADR-0037): who did what to which target, from where, in which request.
 *
 * The context must never hold secrets, passwords, codes or call content;
 * callers pass identifiers and before/after values that are safe to show
 * the tenant's administrators.
 */
final readonly class AuditLog
{
    /**
     * Resolved per call: the tenant context and the request are scoped to
     * the current request, and listeners holding this service outlive it.
     */
    public function __construct(private Container $container) {}

    /**
     * @param  array<string, mixed>  $context
     */
    public function record(
        string $action,
        ?Model $target = null,
        array $context = [],
        ?ActorType $actorType = null,
        ?string $actorId = null,
    ): AuditEvent {
        $tenants = $this->container->make(TenantContext::class);
        $request = $this->container->make(Request::class);
        // Only a tenant user signed in on the tenant guard is derived as the
        // actor; system events carry no actor, and platform staff are always
        // named explicitly by the caller (App\Platform\PlatformAudit).
        if ($actorType === null && $actorId === null) {
            $user = $this->container->make(AuthFactory::class)->guard('web')->user();
            $actorId = $user?->getAuthIdentifier() !== null ? (string) $user->getAuthIdentifier() : null;
        }
        $actorType ??= $actorId !== null ? ActorType::User : ActorType::System;
        $requestId = Context::get('request_id');
        $userAgent = $request->userAgent();

        $event = new AuditEvent;
        $event->fill([
            'tenant_id' => $tenants->requireId(),
            'actor_type' => $actorType->value,
            'actor_id' => $actorId,
            'action' => $action,
            'target_type' => $target !== null ? Str::snake(class_basename($target)) : null,
            'target_id' => $target?->getKey() !== null ? (string) $target->getKey() : null,
            'ip' => $request->ip(),
            'user_agent' => $userAgent !== null ? Str::limit($userAgent, 509) : null,
            'request_id' => is_string($requestId) ? $requestId : null,
            'context' => $context,
        ]);
        $event->save();

        return $event;
    }
}
