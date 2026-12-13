<?php

declare(strict_types=1);

use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Platform administration console (ADR-0048).
 *
 * platform_staff is the console's allow-list: SellTickets staff identified
 * by their opaque IAM Identity Center user id. It holds no tenant data, so
 * it has no tenant_id and no row-level security. Staff are added and
 * disabled only by the platform:staff command run as an operations request
 * (ADR-0047); the console itself only reads the list and records sign-ins.
 * An entry alone grants nothing: the person must also be assigned to the
 * console application in Identity Center and pass its MFA.
 *
 * platform_audit_events is the console's own append-only, hash-chained
 * log (same design as audit_events, one chain). Actions on a tenant are
 * also written to that tenant's audit_events so the tenant sees them.
 *
 * saml_assertions remembers accepted assertion ids until they expire, so a
 * captured SAML response cannot be replayed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_staff', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('identity_center_user_id', 64)->unique();
            $table->string('display_name', 255)->nullable();
            $table->timestampTz('last_signed_in_at')->nullable();
            $table->timestampTz('disabled_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE platform_staff ADD CONSTRAINT platform_staff_identity_check CHECK (identity_center_user_id ~ '^[0-9a-f-]{10,64}$')");
        RowLevelSecurity::grantToApplication('platform_staff', ['SELECT', 'INSERT']);
        DB::statement('GRANT UPDATE (display_name, last_signed_in_at, disabled_at, updated_at) ON platform_staff TO '.RowLevelSecurity::APPLICATION_ROLE);

        Schema::create('platform_audit_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->bigInteger('sequence')->unique();
            $table->timestampTz('occurred_at')->useCurrent();
            $table->foreignUuid('staff_id')->nullable()->constrained('platform_staff')->restrictOnDelete();
            $table->string('action', 96);
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('target_type', 64)->nullable();
            $table->string('target_id', 64)->nullable();
            $table->ipAddress('ip')->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('request_id', 64)->nullable();
            $table->jsonb('context')->default('{}');
            $table->binary('previous_hash')->nullable();
            $table->binary('hash');
            $table->index('occurred_at');
        });
        DB::statement("ALTER TABLE platform_audit_events ADD CONSTRAINT platform_audit_events_action_check CHECK (action ~ '^[a-z][a-z0-9_]*(\\.[a-z][a-z0-9_]*)+$')");
        DB::statement("ALTER TABLE platform_audit_events ADD CONSTRAINT platform_audit_events_context_check CHECK (jsonb_typeof(context) = 'object')");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_audit_event_canonical(e platform_audit_events) RETURNS bytea
            LANGUAGE sql IMMUTABLE PARALLEL SAFE AS $$
                SELECT convert_to(jsonb_build_array(
                    e.id, e.sequence,
                    to_char(e.occurred_at AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"'),
                    e.staff_id, e.action, e.tenant_id, e.target_type, e.target_id,
                    host(e.ip), e.user_agent, e.request_id, e.context
                )::text, 'UTF8')
            $$
        SQL);
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_audit_events_chain() RETURNS trigger
            LANGUAGE plpgsql SET search_path = public, pg_temp AS $$
            DECLARE
                last_sequence bigint;
                last_hash bytea;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtextextended('platform_audit_events', 0));
                SELECT sequence, hash INTO last_sequence, last_hash
                FROM platform_audit_events ORDER BY sequence DESC LIMIT 1;
                NEW.occurred_at := statement_timestamp();
                NEW.sequence := COALESCE(last_sequence, 0) + 1;
                NEW.previous_hash := last_hash;
                NEW.hash := sha256(COALESCE(last_hash, '\x'::bytea) || platform_audit_event_canonical(NEW));
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER platform_audit_events_chain BEFORE INSERT ON platform_audit_events FOR EACH ROW EXECUTE FUNCTION platform_audit_events_chain()');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_audit_events_refuse_change() RETURNS trigger
            LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'platform_audit_events is append-only (% refused)', TG_OP USING ERRCODE = 'insufficient_privilege';
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER platform_audit_events_append_only BEFORE UPDATE OR DELETE ON platform_audit_events FOR EACH ROW EXECUTE FUNCTION platform_audit_events_refuse_change()');
        DB::statement('CREATE TRIGGER platform_audit_events_no_truncate BEFORE TRUNCATE ON platform_audit_events FOR EACH STATEMENT EXECUTE FUNCTION platform_audit_events_refuse_change()');
        RowLevelSecurity::grantToApplication('platform_audit_events', ['SELECT', 'INSERT']);
        // Platform records, never tenant records: a session bound to any
        // tenant can neither read nor write them, even through a coding
        // mistake. Only the console, which binds no tenant, can.
        DB::statement('ALTER TABLE platform_audit_events ENABLE ROW LEVEL SECURITY');
        DB::statement('ALTER TABLE platform_audit_events FORCE ROW LEVEL SECURITY');
        DB::statement('CREATE POLICY tenant_isolation ON platform_audit_events USING (app_current_tenant() IS NULL) WITH CHECK (app_current_tenant() IS NULL)');

        // The console lists every tenant before any is bound. A definer
        // function owned by the schema owner returns directory facts only
        // (no users, calls or settings), mirroring tenant_id_for_host.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION platform_tenant_directory()
            RETURNS TABLE (id uuid, slug text, name text, status text, default_locale text, created_at timestamptz, hosts text[])
            LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
                SELECT t.id, t.slug::text, t.name::text, t.status::text, t.default_locale::text, t.created_at,
                       COALESCE(array_agg(d.host::text ORDER BY d.host) FILTER (WHERE d.host IS NOT NULL), '{}')
                FROM tenants t LEFT JOIN tenant_domains d ON d.tenant_id = t.id
                GROUP BY t.id
                ORDER BY t.created_at DESC
            $$
        SQL);
        DB::statement('REVOKE ALL ON FUNCTION platform_tenant_directory() FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION platform_tenant_directory() TO '.RowLevelSecurity::APPLICATION_ROLE);

        Schema::create('saml_assertions', function (Blueprint $table): void {
            $table->string('id', 255)->primary();
            $table->timestampTz('expires_at')->index();
        });
        RowLevelSecurity::grantToApplication('saml_assertions', ['SELECT', 'INSERT', 'DELETE']);
    }

    public function down(): void
    {
        Schema::dropIfExists('saml_assertions');
        DB::statement('DROP FUNCTION IF EXISTS platform_tenant_directory()');
        DB::statement('DROP FUNCTION IF EXISTS platform_audit_event_canonical(platform_audit_events)');
        Schema::dropIfExists('platform_audit_events');
        DB::statement('DROP FUNCTION IF EXISTS platform_audit_events_chain()');
        DB::statement('DROP FUNCTION IF EXISTS platform_audit_events_refuse_change()');
        Schema::dropIfExists('platform_staff');
    }
};
