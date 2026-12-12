<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Seeds nothing: tenants are created only through `php artisan
 * tenant:provision`, which goes through the same isolation checks as
 * production, so no environment holds rows that bypassed them.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void {}
}
