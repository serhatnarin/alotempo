<?php

declare(strict_types=1);

use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Tenants, their hostnames and their users, with forced row-level security
 * (ADR-0005). Runs as the schema owner (connection pgsql_owner).
 */
return new class extends Migration
{
    public function up(): void
    {
        RowLevelSecurity::installHelpers();

        Schema::create('tenants', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 63)->unique();
            $table->string('name');
            $table->string('default_locale', 5)->default('en');
            $table->string('status', 16)->default('active');
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_status_check CHECK (status IN ('active', 'suspended', 'offboarding'))");
        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_locale_check CHECK (default_locale IN ('en', 'tr'))");
        RowLevelSecurity::enableForTenantTable('tenants', 'id');

        Schema::create('tenant_domains', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('host')->unique();
            $table->timestampsTz();
        });
        RowLevelSecurity::enableForTenantTable('tenant_domains');

        // Resolves the tenant for a request host before any tenant is bound.
        // SECURITY DEFINER runs as the owner and returns only the tenant id
        // of an active tenant, nothing else; the owner_read policies give it
        // the cross-tenant read it needs.
        RowLevelSecurity::allowOwnerRead('tenants');
        RowLevelSecurity::allowOwnerRead('tenant_domains');
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION tenant_id_for_host(requested_host text) RETURNS uuid
            LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public, pg_temp AS $$
                SELECT d.tenant_id
                FROM tenant_domains d
                JOIN tenants t ON t.id = d.tenant_id
                WHERE d.host = lower(requested_host) AND t.status = 'active'
            $$
        SQL);
        DB::statement('REVOKE ALL ON FUNCTION tenant_id_for_host(text) FROM PUBLIC');
        DB::statement('GRANT EXECUTE ON FUNCTION tenant_id_for_host(text) TO '.RowLevelSecurity::APPLICATION_ROLE);

        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->timestampTz('email_verified_at')->nullable();
            $table->string('password');
            $table->string('locale', 5)->default('en');
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestampTz('two_factor_confirmed_at')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
            $table->unique(['tenant_id', 'email']);
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_locale_check CHECK (locale IN ('en', 'tr'))");
        RowLevelSecurity::enableForTenantTable('users');

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('email');
            $table->string('token');
            $table->timestampTz('created_at')->nullable();
            $table->primary(['tenant_id', 'email']);
        });
        RowLevelSecurity::enableForTenantTable('password_reset_tokens');

        Schema::create('sessions', function (Blueprint $table): void {
            $table->string('id')->primary();
            $table->foreignUuid('tenant_id')->nullable()->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
        // Sessions are read before a user is known; they are keyed by an
        // unguessable id and carry no tenant data beyond the encrypted payload.
        RowLevelSecurity::grantToApplication('sessions');
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        DB::statement('DROP FUNCTION IF EXISTS tenant_id_for_host(text)');
        Schema::dropIfExists('tenant_domains');
        Schema::dropIfExists('tenants');
        DB::statement('DROP FUNCTION IF EXISTS app_current_tenant()');
    }
};
