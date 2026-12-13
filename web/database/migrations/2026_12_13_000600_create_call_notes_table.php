<?php

declare(strict_types=1);

use App\Database\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Wrap-up notes (ADR-0044): one note per call, written by the agent who
 * handled it. The body is call content, so it is stored encrypted by the
 * application (rulebook 03) and never logged. Notes live and die with
 * their call record (retention follows the call detail record).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE call_records ADD CONSTRAINT call_records_tenant_id_id_unique UNIQUE (tenant_id, id)');
        DB::statement(<<<'SQL'
            CREATE TABLE call_notes (
                id uuid PRIMARY KEY,
                tenant_id uuid NOT NULL REFERENCES tenants (id) ON DELETE CASCADE,
                call_record_id uuid NOT NULL,
                user_id uuid NOT NULL,
                body text NOT NULL,
                created_at timestamptz NOT NULL,
                updated_at timestamptz NOT NULL,
                CONSTRAINT call_notes_one_per_call UNIQUE (tenant_id, call_record_id),
                FOREIGN KEY (tenant_id, call_record_id) REFERENCES call_records (tenant_id, id) ON DELETE CASCADE,
                FOREIGN KEY (tenant_id, user_id) REFERENCES users (tenant_id, id) ON DELETE CASCADE
            )
        SQL);
        RowLevelSecurity::enableForTenantTable('call_notes');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS call_notes');
        DB::statement('ALTER TABLE call_records DROP CONSTRAINT IF EXISTS call_records_tenant_id_id_unique');
    }
};
