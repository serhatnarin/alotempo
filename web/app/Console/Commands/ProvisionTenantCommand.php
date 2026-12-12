<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Tenancy\ProvisionTenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

#[Signature('tenant:provision {slug : URL-safe short name} {name : Display name} {host : Hostname the tenant signs in on} {--locale=en : Default language (en or tr)}')]
#[Description('Create a tenant and its first hostname')]
final class ProvisionTenantCommand extends Command
{
    public function handle(ProvisionTenant $provision): int
    {
        $input = [
            'slug' => $this->argument('slug'),
            'name' => $this->argument('name'),
            'host' => $this->argument('host'),
            'locale' => $this->option('locale'),
        ];

        $validator = Validator::make($input, [
            'slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/'],
            'name' => ['required', 'string', 'max:255'],
            'host' => ['required', 'string', 'max:253', 'regex:/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i'],
            'locale' => ['required', 'in:en,tr'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::INVALID;
        }

        /** @var array{slug: string, name: string, host: string, locale: string} $valid */
        $valid = $validator->validated();
        $tenant = $provision($valid['slug'], $valid['name'], $valid['host'], $valid['locale']);

        $this->components->info("Tenant {$tenant->slug} created with id {$tenant->id}.");

        return self::SUCCESS;
    }
}
