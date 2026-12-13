<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Database-enforced tenant isolation (ADR-0005, rulebook 02).
 *
 * Every tenant table gets FORCED row-level security with one policy: a row
 * is visible and writable only when its tenant_id equals the tenant bound
 * to the current database session. The application role has no BYPASSRLS
 * and does not own the tables, so no query it runs can cross tenants, even
 * one that forgets an application-level scope.
 */
final class RowLevelSecurity
{
    public const string APPLICATION_ROLE = 'alotempo_app';

    /** Role of the call-control service (ADR-0042): reads routing data, reserves agents, writes call records. */
    public const string CALL_CONTROL_ROLE = 'alotempo_call_control';

    /** Creates the helper that reads the tenant bound to the session. */
    public static function installHelpers(): void
    {
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION app_current_tenant() RETURNS uuid
            LANGUAGE sql STABLE PARALLEL SAFE AS $$
                SELECT NULLIF(current_setting('app.tenant_id', true), '')::uuid
            $$
        SQL);
    }

    /**
     * @param  list<'SELECT'|'INSERT'|'UPDATE'|'DELETE'>  $privileges  what the application role may do
     */
    public static function enableForTenantTable(
        string $table,
        string $column = 'tenant_id',
        array $privileges = ['SELECT', 'INSERT', 'UPDATE', 'DELETE'],
    ): void {
        self::assertIdentifier($table);
        self::assertIdentifier($column);

        if ($column !== 'id') {
            // Rows inserted without an explicit tenant (framework tables such
            // as password reset tokens) belong to the bound tenant; the
            // policy's WITH CHECK still rejects inserts with no tenant bound.
            DB::statement("ALTER TABLE {$table} ALTER COLUMN {$column} SET DEFAULT app_current_tenant()");
        }
        DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
        DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
        DB::statement(
            "CREATE POLICY tenant_isolation ON {$table} "
            ."USING ({$column} = app_current_tenant()) "
            ."WITH CHECK ({$column} = app_current_tenant())"
        );
        self::grantToApplication($table, $privileges);
    }

    /**
     * @param  list<'SELECT'|'INSERT'|'UPDATE'|'DELETE'>  $privileges
     */
    public static function grantToApplication(
        string $table,
        array $privileges = ['SELECT', 'INSERT', 'UPDATE', 'DELETE'],
    ): void {
        self::grant(self::APPLICATION_ROLE, $table, $privileges);
    }

    /**
     * Grants the call-control service table privileges. Row-level security
     * still binds it to the tenant set on its transaction.
     *
     * @param  list<'SELECT'|'INSERT'|'UPDATE'|'DELETE'>  $privileges
     * @param  list<string>  $updatableColumns  limits UPDATE to these columns when given
     */
    public static function grantToCallControl(string $table, array $privileges, array $updatableColumns = []): void
    {
        $plain = $updatableColumns === [] ? $privileges : array_values(array_diff($privileges, ['UPDATE']));
        if ($plain !== []) {
            self::grant(self::CALL_CONTROL_ROLE, $table, $plain);
        }
        if ($updatableColumns !== []) {
            if (! in_array('UPDATE', $privileges, true)) {
                throw new InvalidArgumentException('Updatable columns need the UPDATE privilege.');
            }
            self::assertIdentifier($table);
            foreach ($updatableColumns as $column) {
                self::assertIdentifier($column);
            }
            DB::statement('GRANT UPDATE ('.implode(', ', $updatableColumns).") ON {$table} TO ".self::CALL_CONTROL_ROLE);
        }
    }

    /**
     * @param  list<'SELECT'|'INSERT'|'UPDATE'|'DELETE'>  $privileges
     */
    private static function grant(string $role, string $table, array $privileges): void
    {
        self::assertIdentifier($table);
        $allowed = ['SELECT', 'INSERT', 'UPDATE', 'DELETE'];
        if ($privileges === [] || array_diff($privileges, $allowed) !== []) {
            throw new InvalidArgumentException('Unknown or empty table privilege list.');
        }
        DB::statement('GRANT '.implode(', ', array_unique($privileges))." ON {$table} TO {$role}");
    }

    /**
     * Lets the schema owner read every row of a table, for SECURITY DEFINER
     * functions that must look across tenants before one is bound (hostname
     * resolution). FORCE ROW LEVEL SECURITY applies to the owner too, so
     * this policy is the only cross-tenant read path, and only code running
     * as the owner (migrations and audited definer functions) can use it.
     */
    public static function allowOwnerRead(string $table): void
    {
        self::assertIdentifier($table);
        DB::statement("CREATE POLICY owner_read ON {$table} FOR SELECT TO CURRENT_USER USING (true)");
    }

    /** Lets the application role draw ids from a table's identity sequence. */
    public static function grantSequenceToApplication(string $table, string $column = 'id'): void
    {
        self::assertIdentifier($table);
        self::assertIdentifier($column);
        $role = self::APPLICATION_ROLE;
        DB::statement("GRANT USAGE ON SEQUENCE {$table}_{$column}_seq TO {$role}");
    }

    private static function assertIdentifier(string $name): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]{0,62}$/', $name) !== 1) {
            throw new InvalidArgumentException("Invalid SQL identifier: {$name}");
        }
    }
}
