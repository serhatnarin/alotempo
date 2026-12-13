<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Authorization\Role;
use App\Invitations\InviteUser;
use App\Models\PlatformStaff;
use App\Platform\PlatformAudit;
use App\Tenancy\ProvisionTenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use UnexpectedValueException;

/**
 * Platform console: call centres (ADR-0048). Staff see the tenant
 * directory (no tenant data), create tenants and invite each one's first
 * owner; every action is audited on the platform and in the tenant's log.
 */
final class TenantsController
{
    public function index(ConnectionInterface $db): Response
    {
        $tenants = array_map(self::directoryEntry(...), $db->select('SELECT * FROM platform_tenant_directory()'));

        return Inertia::render('console/tenants', ['tenants' => $tenants]);
    }

    public function store(Request $request, ProvisionTenant $provision, PlatformAudit $audit, ConnectionInterface $db): RedirectResponse
    {
        // Uniqueness is checked through the directory: no tenant is bound
        // here, so row-level security hides every tenant row from a plain
        // query (the database's unique constraints still back this up).
        $slugTaken = static function (string $attribute, mixed $value, Closure $fail) use ($db): void {
            if ($db->scalar('SELECT 1 FROM platform_tenant_directory() WHERE slug = ?', [$value]) !== null) {
                $fail(__('This short name is already used.'));
            }
        };
        $hostTaken = static function (string $attribute, mixed $value, Closure $fail) use ($db): void {
            if ($value === config('platform.console.host')
                || $db->scalar('SELECT 1 FROM platform_tenant_directory() WHERE ? = ANY(hosts)', [$value]) !== null) {
                $fail(__('This address is already used.'));
            }
        };

        /** @var array{slug: string, name: string, host: string, locale: string} $input */
        $input = $request->validate([
            'slug' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $slugTaken],
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'host' => ['required', 'string', 'max:253', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $hostTaken],
            'locale' => ['required', Rule::in(['en', 'tr'])],
        ]);

        $tenant = $provision($input['slug'], $input['name'], $input['host'], $input['locale']);
        $audit->record('platform.tenant.provisioned', $this->staff($request), $tenant->id, $tenant, [
            'slug' => $tenant->slug,
            'host' => $input['host'],
        ]);

        return back()->with('status', __('Call centre created.'));
    }

    public function inviteOwner(
        Request $request,
        string $tenant,
        ConnectionInterface $db,
        TenantContext $tenants,
        InviteUser $invite,
        PlatformAudit $audit,
    ): RedirectResponse {
        abort_unless(Str::isUuid($tenant), 404);
        $exists = $db->scalar("SELECT 1 FROM platform_tenant_directory() WHERE id = ? AND status = 'active'", [$tenant]);
        abort_if($exists === null, 404);

        /** @var array{email: string, name: string, locale: string} $input */
        $input = $request->validate([
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'name' => ['required', 'string', 'max:255'],
            'locale' => ['required', Rule::in(['en', 'tr'])],
        ]);

        $invitation = $tenants->run($tenant, fn () => $invite($input['email'], $input['name'], $input['locale'], [Role::Owner], null));
        $audit->record('platform.tenant.owner_invited', $this->staff($request), $tenant, $invitation);

        return back()->with('status', __('Owner invitation sent.'));
    }

    private function staff(Request $request): PlatformStaff
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof PlatformStaff, 403);

        return $staff;
    }

    /**
     * One row of platform_tenant_directory() as the console page shows it.
     *
     * @return array{id: string, slug: string, name: string, status: string, default_locale: string, created_at: string, hosts: list<string>}
     */
    private static function directoryEntry(object $row): array
    {
        $values = get_object_vars($row);
        $text = static function (string $column) use ($values): string {
            $value = $values[$column] ?? null;
            if (! is_string($value)) {
                throw new UnexpectedValueException("Tenant directory column {$column} is not text.");
            }

            return $value;
        };
        // PostgreSQL returns text[] in its array literal form, e.g. {a.test,b.test};
        // host names never contain commas, quotes or braces.
        $hosts = trim($text('hosts'), '{}');

        return [
            'id' => $text('id'),
            'slug' => $text('slug'),
            'name' => $text('name'),
            'status' => $text('status'),
            'default_locale' => $text('default_locale'),
            'created_at' => $text('created_at'),
            'hosts' => $hosts === '' ? [] : explode(',', $hosts),
        ];
    }
}
