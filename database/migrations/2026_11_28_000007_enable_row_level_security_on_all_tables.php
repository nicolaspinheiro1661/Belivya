<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Supabase exposes every table of the "public" schema through its REST
     * API (PostgREST) to the "anon" and "authenticated" roles. Belivya never
     * uses that API: the Laravel app connects as the database owner and
     * enforces tenant isolation itself (ADR-0002). So, as defense in depth:
     *
     * - Row Level Security is enabled on every table with NO policies, which
     *   denies all rows to any non-owner role (the owner bypasses RLS);
     * - all privileges are revoked from "anon" and "authenticated", now and
     *   for tables created later.
     *
     * A test asserts every table keeps RLS enabled, so a future migration
     * cannot silently expose a new table.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->publicTables() as $table) {
            DB::statement(sprintf('ALTER TABLE public.%s ENABLE ROW LEVEL SECURITY', $this->quote($table)));
        }

        foreach (['anon', 'authenticated'] as $role) {
            if (! $this->roleExists($role)) {
                continue;
            }

            DB::statement("REVOKE ALL ON ALL TABLES IN SCHEMA public FROM {$role}");
            DB::statement("REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM {$role}");
            DB::statement("REVOKE ALL ON ALL FUNCTIONS IN SCHEMA public FROM {$role}");
            DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON TABLES FROM {$role}");
            DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON SEQUENCES FROM {$role}");
            DB::statement("ALTER DEFAULT PRIVILEGES IN SCHEMA public REVOKE ALL ON FUNCTIONS FROM {$role}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->publicTables() as $table) {
            DB::statement(sprintf('ALTER TABLE public.%s DISABLE ROW LEVEL SECURITY', $this->quote($table)));
        }
    }

    /**
     * @return list<string>
     */
    private function publicTables(): array
    {
        return array_values(array_map(
            'strval',
            DB::table('pg_tables')->where('schemaname', 'public')->pluck('tablename')->all(),
        ));
    }

    private function roleExists(string $role): bool
    {
        return DB::selectOne('SELECT 1 AS present FROM pg_roles WHERE rolname = ?', [$role]) !== null;
    }

    private function quote(string $identifier): string
    {
        return '"'.str_replace('"', '""', $identifier).'"';
    }
};
