<?php

declare(strict_types=1);

use App\Authorization\Role;
use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Tenant-scoped role assignments (rulebook 03, ADR-0038). Changes go through
 * App\Authorization\AssignRoles, which writes an audit event in the same
 * transaction.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Lets tenant-owned tables reference a user together with its tenant,
        // so a row can never point at another tenant's user.
        Schema::table('users', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'users_tenant_id_id_unique');
        });

        Schema::create('role_assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('user_id');
            $table->string('role', 16);
            $table->uuid('assigned_by')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['user_id', 'role']);
            $table->index(['tenant_id', 'role']);
            // The user must belong to the same tenant as the assignment.
            $table->foreign(['tenant_id', 'user_id'])->references(['tenant_id', 'id'])->on('users')->cascadeOnDelete();
        });

        $roles = implode(', ', array_map(fn (string $role): string => "'{$role}'", Role::values()));
        DB::statement("ALTER TABLE role_assignments ADD CONSTRAINT role_assignments_role_check CHECK (role IN ({$roles}))");
        RowLevelSecurity::enableForTenantTable('role_assignments');
    }

    public function down(): void
    {
        Schema::dropIfExists('role_assignments');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_tenant_id_id_unique');
        });
    }
};
