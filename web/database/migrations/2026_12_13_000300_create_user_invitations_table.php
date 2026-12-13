<?php

declare(strict_types=1);

use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Invitations to join a tenant (ADR-0039). Only the SHA-256 of the one-time
 * token is stored, so a database read cannot be turned into a sign-up.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('email');
            $table->string('name');
            $table->string('locale', 5);
            $table->jsonb('roles');
            $table->char('token_hash', 64)->unique();
            $table->uuid('invited_by')->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('accepted_at')->nullable();
            $table->uuid('accepted_user_id')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();
            $table->index(['tenant_id', 'email']);
        });

        // Same-tenant inviter; deleting the inviter keeps the invitation.
        DB::statement('ALTER TABLE user_invitations ADD CONSTRAINT user_invitations_invited_by_foreign FOREIGN KEY (tenant_id, invited_by) REFERENCES users (tenant_id, id) ON DELETE SET NULL (invited_by)');
        DB::statement('ALTER TABLE user_invitations ADD CONSTRAINT user_invitations_accepted_user_foreign FOREIGN KEY (tenant_id, accepted_user_id) REFERENCES users (tenant_id, id) ON DELETE SET NULL (accepted_user_id)');
        DB::statement("ALTER TABLE user_invitations ADD CONSTRAINT user_invitations_locale_check CHECK (locale IN ('en', 'tr'))");
        DB::statement("ALTER TABLE user_invitations ADD CONSTRAINT user_invitations_roles_check CHECK (jsonb_typeof(roles) = 'array' AND jsonb_array_length(roles) > 0)");
        DB::statement('ALTER TABLE user_invitations ADD CONSTRAINT user_invitations_state_check CHECK (accepted_at IS NULL OR revoked_at IS NULL)');
        // One open invitation per address and tenant.
        DB::statement('CREATE UNIQUE INDEX user_invitations_open_unique ON user_invitations (tenant_id, lower(email)) WHERE accepted_at IS NULL AND revoked_at IS NULL');
        RowLevelSecurity::enableForTenantTable('user_invitations');

        // Platform operations (tenant:invite-owner) address a tenant by slug
        // before one is bound; returns the id of an active tenant only.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION tenant_id_for_slug(requested_slug text) RETURNS uuid
            LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
                SELECT id FROM tenants WHERE slug = lower(requested_slug) AND status = 'active'
            $$
        SQL);
        DB::statement('REVOKE ALL ON FUNCTION tenant_id_for_slug(text) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION tenant_id_for_slug(text) TO '.RowLevelSecurity::APPLICATION_ROLE);
    }

    public function down(): void
    {
        DB::statement('DROP FUNCTION IF EXISTS tenant_id_for_slug(text)');
        Schema::dropIfExists('user_invitations');
    }
};
