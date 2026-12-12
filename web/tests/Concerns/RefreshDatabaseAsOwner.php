<?php

declare(strict_types=1);

namespace Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabase;

/**
 * Migrations run as the schema owner, exactly as in a deploy; the tests
 * themselves then run as the application role that row-level security
 * applies to.
 */
trait RefreshDatabaseAsOwner
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    protected function migrateFreshUsing()
    {
        return [
            '--database' => 'pgsql_owner',
            '--drop-views' => $this->shouldDropViews(),
            '--drop-types' => $this->shouldDropTypes(),
            '--seed' => $this->shouldSeed(),
        ];
    }
}
