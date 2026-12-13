<?php

declare(strict_types=1);

use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Append-only, tamper-evident audit log (rulebook 03, ADR-0037).
 *
 * Each tenant has its own hash chain: a BEFORE INSERT trigger serialises
 * inserts per tenant, numbers the event and stores
 * sha256(previous hash || canonical event), so any edited, removed or
 * reordered event breaks verification (audit:verify). The application role
 * may only SELECT and INSERT; a trigger refuses UPDATE, DELETE and TRUNCATE
 * for every role, the schema owner included. Retention purges arrive with
 * the retention jobs under their own ADR.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->bigInteger('sequence');
            $table->timestampTz('occurred_at')->useCurrent();
            $table->string('actor_type', 16);
            $table->uuid('actor_id')->nullable();
            $table->string('action', 96);
            $table->string('target_type', 64)->nullable();
            $table->string('target_id', 64)->nullable();
            $table->ipAddress('ip')->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->jsonb('context')->default('{}');
            $table->binary('previous_hash')->nullable();
            $table->binary('hash');
            $table->unique(['tenant_id', 'sequence']);
            $table->index(['tenant_id', 'occurred_at']);
        });

        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT audit_events_actor_type_check CHECK (actor_type IN ('user', 'platform_staff', 'system'))");
        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT audit_events_action_check CHECK (action ~ '^[a-z][a-z0-9_]*(\\.[a-z][a-z0-9_]*)+$')");
        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT audit_events_context_check CHECK (jsonb_typeof(context) = 'object')");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_event_canonical(e audit_events) RETURNS bytea
            LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$
                SELECT convert_to(jsonb_build_array(
                    e.id, e.tenant_id, e.sequence,
                    to_char(e.occurred_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"'),
                    e.actor_type, e.actor_id, e.action, e.target_type, e.target_id,
                    host(e.ip), e.user_agent, e.request_id, e.context
                )::text, 'UTF8')
            $$
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_events_chain() RETURNS trigger
            LANGUAGE plpgsql SET search_path = public, pg_temp AS $$
            DECLARE
                last_sequence bigint;
                last_hash bytea;
            BEGIN
                -- One writer per tenant chain at a time, released at commit.
                PERFORM pg_advisory_xact_lock(hashtextextended('audit_events:' || NEW.tenant_id::text, 0));
                SELECT sequence, hash INTO last_sequence, last_hash
                FROM audit_events WHERE tenant_id = NEW.tenant_id
                ORDER BY sequence DESC LIMIT 1;
                NEW.occurred_at := statement_timestamp();
                NEW.sequence := COALESCE(last_sequence, 0) + 1;
                NEW.previous_hash := last_hash;
                NEW.hash := sha256(COALESCE(last_hash, '\x'::bytea) || audit_event_canonical(NEW));
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER audit_events_chain BEFORE INSERT ON audit_events FOR EACH ROW EXECUTE FUNCTION audit_events_chain()');

        // Verification runs in the database, as the caller: row-level
        // security still limits the application role to its own tenant.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_chain_status(chain_tenant uuid, OUT events bigint, OUT first_broken_sequence bigint)
            LANGUAGE sql STABLE SET search_path = public, pg_temp AS $$
                WITH chain AS (
                    SELECT
                        e.sequence,
                        row_number() OVER (ORDER BY e.sequence) AS position,
                        e.hash = sha256(COALESCE(e.previous_hash, '\x'::bytea) || audit_event_canonical(e)) AS hash_ok,
                        e.previous_hash IS NOT DISTINCT FROM lag(e.hash) OVER (ORDER BY e.sequence) AS link_ok
                    FROM audit_events e
                    WHERE e.tenant_id = chain_tenant
                )
                SELECT
                    count(*),
                    min(sequence) FILTER (WHERE NOT hash_ok OR NOT link_ok OR sequence <> position)
                FROM chain
            $$
        SQL);

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION audit_events_refuse_change() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'audit_events is append-only (% refused)', TG_OP USING ERRCODE = 'insufficient_privilege';
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER audit_events_append_only BEFORE UPDATE OR DELETE ON audit_events FOR EACH ROW EXECUTE FUNCTION audit_events_refuse_change()');
        DB::statement('CREATE TRIGGER audit_events_no_truncate BEFORE TRUNCATE ON audit_events FOR EACH STATEMENT EXECUTE FUNCTION audit_events_refuse_change()');

        RowLevelSecurity::enableForTenantTable('audit_events', privileges: ['SELECT', 'INSERT']);
    }

    public function down(): void
    {
        // Rolling back drops the log. Allowed only before production holds
        // audit history: a deployed environment never runs this down path.
        DB::statement('DROP FUNCTION IF EXISTS audit_chain_status(uuid)');
        DB::statement('DROP FUNCTION IF EXISTS audit_event_canonical(audit_events)');
        Schema::dropIfExists('audit_events');
        DB::statement('DROP FUNCTION IF EXISTS audit_events_chain()');
        DB::statement('DROP FUNCTION IF EXISTS audit_events_refuse_change()');
    }
};
