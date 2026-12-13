<?php

declare(strict_types=1);

use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Call-control instance leases (ADR-0042). Each running instance keeps a
 * heartbeat row; every agent reservation names the instance holding it.
 * When an instance dies, its heartbeat goes stale and the surviving
 * instances release its reservations and close its call records, so no
 * agent stays "on a call" that no longer exists.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Platform table: no tenant data, only instance ids and times.
        DB::statement(<<<'SQL'
            CREATE TABLE call_control_instances (
                id uuid PRIMARY KEY,
                started_at timestamptz NOT NULL DEFAULT now(),
                heartbeat_at timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('GRANT SELECT, INSERT, UPDATE, DELETE ON call_control_instances TO '.RowLevelSecurity::CALL_CONTROL_ROLE);

        DB::statement('ALTER TABLE agent_states ADD COLUMN reserved_by uuid');
        DB::statement('GRANT UPDATE (reserved_by) ON agent_states TO '.RowLevelSecurity::CALL_CONTROL_ROLE);

        // Which tenants have reservations held by a dead instance. Runs as
        // the owner through owner_read and returns tenant ids only; the
        // release itself happens per tenant under row-level security.
        RowLevelSecurity::allowOwnerRead('agent_states');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION tenants_with_orphaned_reservations(stale_after interval)
            RETURNS SETOF uuid
            LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
                SELECT DISTINCT a.tenant_id
                FROM agent_states a
                LEFT JOIN call_control_instances i ON i.id = a.reserved_by
                WHERE a.active_call_id IS NOT NULL
                  AND (i.id IS NULL OR i.heartbeat_at < now() - stale_after)
            $$
        SQL);
        DB::statement('REVOKE ALL ON FUNCTION tenants_with_orphaned_reservations(interval) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION tenants_with_orphaned_reservations(interval) TO '.RowLevelSecurity::CALL_CONTROL_ROLE);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS tenants_with_orphaned_reservations(interval)');
        DB::statement('DROP POLICY IF EXISTS owner_read ON agent_states');
        DB::statement('ALTER TABLE agent_states DROP COLUMN IF EXISTS reserved_by');
        DB::statement('DROP TABLE IF EXISTS call_control_instances');
    }
};
