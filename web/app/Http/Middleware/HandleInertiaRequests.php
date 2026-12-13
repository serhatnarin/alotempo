<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Authorization\Permission;
use App\Models\PlatformStaff;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(private readonly TenantContext $tenants) {}

    /** @return array<string, mixed> */
    public function share(Request $request): array
    {
        $user = $request->user();
        $tenantId = $this->tenants->id();

        return [
            ...parent::share($request),
            'locale' => app()->getLocale(),
            'translations' => fn (): array => $this->translations(app()->getLocale()),
            'tenant' => fn (): ?array => $tenantId === null ? null : Tenant::query()->whereKey($tenantId)->first(['name'])?->only('name'),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'locale' => $user->locale,
                    'two_factor_enabled' => $user->two_factor_confirmed_at !== null,
                    // For showing or hiding controls only; the server checks
                    // every action again.
                    'permissions' => array_map(fn (Permission $p): string => $p->value, $user->permissions()),
                ] : null,
            ],
            // Platform console staff (ADR-0048); never set on a tenant host.
            'staff' => $user instanceof PlatformStaff ? ['name' => $user->display_name] : null,
            'status' => fn (): mixed => $request->session()->get('status'),
        ];
    }

    /** @return array<string, string> */
    private function translations(string $locale): array
    {
        $path = lang_path("{$locale}.json");
        if (! File::exists($path)) {
            return [];
        }

        /** @var array<string, string> $strings */
        $strings = File::json($path);

        return $strings;
    }
}
