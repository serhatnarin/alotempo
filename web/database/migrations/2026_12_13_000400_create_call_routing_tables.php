<?php

declare(strict_types=1);

use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Call routing data, agent state and call detail records (ADR-0042). Every
 * table is a tenant table with forced row-level security, and every
 * reference is a composite (tenant_id, id) key so a row can never point at
 * another tenant's queue, number or user. The call-control role gets only
 * the privileges it needs; the two definer functions are its only way to
 * learn a tenant before one is bound, and they return identifiers only.
 */
return new class extends Migration
{
    private const string E164 = '^\+[1-9][0-9]{1,14}$';

    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE call_queues (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenants (id) ON DELETE CASCADE,
                name varchar(80) NOT NULL,
                ring_timeout_seconds smallint NOT NULL DEFAULT 20 CHECK (ring_timeout_seconds BETWEEN 5 AND 120),
                max_wait_seconds smallint NOT NULL DEFAULT 300 CHECK (max_wait_seconds BETWEEN 10 AND 3600),
                created_at timestamptz,
                updated_at timestamptz,
                CONSTRAINT call_queues_name_unique UNIQUE (tenant_id, name),
                CONSTRAINT call_queues_tenant_id_id_unique UNIQUE (tenant_id, id),
                CONSTRAINT call_queues_name_check CHECK (length(btrim(name)) > 0)
            )
        SQL);
        RowLevelSecurity::enableForTenantTable('call_queues');

        DB::statement(<<<'SQL'
            CREATE TABLE call_queue_members (
                tenant_id uuid NOT NULL REFERENCES tenants (id) ON DELETE CASCADE,
                queue_id uuid NOT NULL,
                user_id uuid NOT NULL,
                created_at timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (queue_id, user_id),
                FOREIGN KEY (tenant_id, queue_id) REFERENCES call_queues (tenant_id, id) ON DELETE CASCADE,
                FOREIGN KEY (tenant_id, user_id) REFERENCES users (tenant_id, id) ON DELETE CASCADE
            )
        SQL);
        DB::statement('CREATE INDEX call_queue_members_user_index ON call_queue_members (tenant_id, user_id)');
        RowLevelSecurity::enableForTenantTable('call_queue_members', privileges: ['SELECT', 'INSERT', 'DELETE']);

        $e164 = self::E164;
        DB::statement(<<<SQL
            CREATE TABLE phone_numbers (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenants (id) ON DELETE CASCADE,
                e164 varchar(16) NOT NULL UNIQUE CHECK (e164 ~ '{$e164}'),
                carrier_route_set integer NOT NULL CHECK (carrier_route_set >= 100),
                inbound_queue_id uuid,
                is_default_caller_id boolean NOT NULL DEFAULT false,
                created_at timestamptz,
                updated_at timestamptz,
                CONSTRAINT phone_numbers_tenant_id_id_unique UNIQUE (tenant_id, id),
                FOREIGN KEY (tenant_id, inbound_queue_id) REFERENCES call_queues (tenant_id, id) ON DELETE SET NULL (inbound_queue_id)
            )
        SQL);
        DB::statement('CREATE UNIQUE INDEX phone_numbers_one_default_caller_id ON phone_numbers (tenant_id) WHERE is_default_caller_id');
        RowLevelSecurity::enableForTenantTable('phone_numbers');

        DB::statement(<<<'SQL'
            CREATE TABLE outbound_dial_prefixes (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenants (id) ON DELETE CASCADE,
                prefix varchar(8) NOT NULL CHECK (prefix ~ '^\+[1-9][0-9]{0,6}$'),
                created_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT outbound_dial_prefixes_unique UNIQUE (tenant_id, prefix)
            )
        SQL);
        RowLevelSecurity::enableForTenantTable('outbound_dial_prefixes', privileges: ['SELECT', 'INSERT', 'DELETE']);

        DB::statement(<<<'SQL'
            CREATE TABLE agent_states (
                user_id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenants (id) ON DELETE CASCADE,
                status varchar(16) NOT NULL DEFAULT 'offline' CHECK (status IN ('offline', 'available', 'break')),
                status_changed_at timestamptz NOT NULL DEFAULT now(),
                active_call_id uuid,
                last_call_ended_at timestamptz,
                FOREIGN KEY (tenant_id, user_id) REFERENCES users (tenant_id, id) ON DELETE CASCADE
            )
        SQL);
        DB::statement('CREATE INDEX agent_states_status_index ON agent_states (tenant_id, status)');
        RowLevelSecurity::enableForTenantTable('agent_states', privileges: ['SELECT', 'INSERT', 'UPDATE']);

        DB::statement(<<<SQL
            CREATE TABLE call_records (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenants (id) ON DELETE CASCADE,
                direction varchar(8) NOT NULL CHECK (direction IN ('inbound', 'outbound')),
                from_e164 varchar(16) CHECK (from_e164 ~ '{$e164}'),
                to_e164 varchar(16) CHECK (to_e164 ~ '{$e164}'),
                phone_number_id uuid,
                queue_id uuid,
                user_id uuid,
                carrier_route_set integer CHECK (carrier_route_set >= 100),
                started_at timestamptz NOT NULL,
                answered_at timestamptz,
                ended_at timestamptz,
                hangup_cause varchar(40),
                FOREIGN KEY (tenant_id, phone_number_id) REFERENCES phone_numbers (tenant_id, id) ON DELETE SET NULL (phone_number_id),
                FOREIGN KEY (tenant_id, queue_id) REFERENCES call_queues (tenant_id, id) ON DELETE SET NULL (queue_id),
                FOREIGN KEY (tenant_id, user_id) REFERENCES users (tenant_id, id) ON DELETE SET NULL (user_id),
                CONSTRAINT call_records_answer_after_start CHECK (answered_at IS NULL OR answered_at >= started_at),
                CONSTRAINT call_records_end_after_start CHECK (ended_at IS NULL OR ended_at >= started_at)
            )
        SQL);
        DB::statement('CREATE INDEX call_records_started_index ON call_records (tenant_id, started_at DESC)');
        DB::statement('CREATE INDEX call_records_user_index ON call_records (tenant_id, user_id, started_at DESC)');
        // Call records are written by call control and only read here.
        RowLevelSecurity::enableForTenantTable('call_records', privileges: ['SELECT']);

        RowLevelSecurity::grantToCallControl('call_queues', ['SELECT']);
        RowLevelSecurity::grantToCallControl('call_queue_members', ['SELECT']);
        RowLevelSecurity::grantToCallControl('phone_numbers', ['SELECT']);
        RowLevelSecurity::grantToCallControl('outbound_dial_prefixes', ['SELECT']);
        RowLevelSecurity::grantToCallControl('agent_states', ['SELECT', 'UPDATE'], ['active_call_id', 'last_call_ended_at']);
        RowLevelSecurity::grantToCallControl('call_records', ['SELECT', 'INSERT', 'UPDATE'], ['answered_at', 'ended_at', 'hangup_cause', 'user_id', 'queue_id']);

        // Tenant resolution before a tenant is bound. The owner_read policies
        // are the only cross-tenant read path, used solely by these audited
        // definer functions; both return identifiers of active tenants only.
        RowLevelSecurity::allowOwnerRead('phone_numbers');
        RowLevelSecurity::allowOwnerRead('users');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION tenant_routing_for_number(dialled_e164 text)
            RETURNS TABLE (tenant_id uuid, phone_number_id uuid)
            LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
                SELECT p.tenant_id, p.id
                FROM phone_numbers p
                JOIN tenants t ON t.id = p.tenant_id
                WHERE p.e164 = dialled_e164 AND t.status = 'active'
            $$
        SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION tenant_id_for_agent(agent_user_id uuid) RETURNS uuid
            LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
                SELECT u.tenant_id
                FROM users u
                JOIN tenants t ON t.id = u.tenant_id
                WHERE u.id = agent_user_id AND t.status = 'active'
            $$
        SQL);
        foreach (['tenant_routing_for_number(text)', 'tenant_id_for_agent(uuid)'] as $function) {
            DB::statement("REVOKE ALL ON FUNCTION {$function} FROM PUBLIC");
            DB::statement("GRANT EXECUTE ON FUNCTION {$function} TO ".RowLevelSecurity::CALL_CONTROL_ROLE);
        }
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS tenant_id_for_agent(uuid)');
        DB::statement('DROP FUNCTION IF EXISTS tenant_routing_for_number(text)');
        DB::statement('DROP POLICY IF EXISTS owner_read ON users');
        foreach (['call_records', 'agent_states', 'outbound_dial_prefixes', 'phone_numbers', 'call_queue_members', 'call_queues'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};
