<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Authorization\Role;
use App\Invitations\InviteUser;
use App\Models\Tenant;
use App\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Platform bootstrap of a tenant's first owner (ADR-0039). The link goes
 * only to the invitee's mailbox; it is never printed or logged.
 */
#[Signature('tenant:invite-owner {tenant : Tenant slug} {email : Address of the owner} {name : Display name} {--locale= : en or tr (default: the tenant language)}')]
#[Description('E-mail an owner invitation for a tenant')]
final class InviteOwnerCommand extends Command
{
    public function handle(TenantContext $tenants, InviteUser $invite): int
    {
        $validator = Validator::make([
            'tenant' => $this->argument('tenant'),
            'email' => $this->argument('email'),
            'name' => $this->argument('name'),
            'locale' => $this->option('locale'),
        ], [
            'tenant' => ['required', 'string', 'max:63'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'name' => ['required', 'string', 'max:255'],
            'locale' => ['nullable', 'in:en,tr'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::INVALID;
        }

        /** @var array{tenant: string, email: string, name: string, locale: string|null} $input */
        $input = $validator->validated();
        $tenantId = DB::scalar('SELECT tenant_id_for_slug(?)', [$input['tenant']]);
        if (! is_string($tenantId)) {
            $this->components->error('No active tenant has that slug.');

            return self::FAILURE;
        }

        $tenants->run($tenantId, function () use ($invite, $input, $tenantId): void {
            $tenant = Tenant::query()->findOrFail($tenantId);
            $invite($input['email'], $input['name'], $input['locale'] ?? $tenant->default_locale, [Role::Owner], null);
        });

        $this->components->info('Owner invitation e-mailed.');

        return self::SUCCESS;
    }
}
