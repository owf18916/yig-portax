<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            $legacy = [
                'sphp_records' => ['royalty_finding', 'service_finding', 'other_finding'],
                'skp_records' => ['royalty_correction', 'service_correction', 'other_correction'],
            ];
            $driver = DB::getDriverName();
            if (!in_array($driver, ['pgsql', 'sqlite'], true)) throw new RuntimeException('Unsupported migration guard driver.');
            if ($driver === 'sqlite' && !(app()->environment('testing') && config('database.connections.sqlite.database') === ':memory:')) throw new RuntimeException('SQLite guard is limited to in-memory tests.');
            if ($driver === 'pgsql') {
                DB::statement("SET LOCAL lock_timeout = '5s'");
                DB::statement('LOCK TABLE sphp_records, skp_records, revisions IN ACCESS EXCLUSIVE MODE');
            }
            foreach ($legacy as $table => $columns) {
                foreach ($columns as $column) {
                    if ($driver === 'pgsql') {
                        $meta = DB::selectOne("SELECT data_type, numeric_precision, numeric_scale, is_nullable, column_default FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = ? AND column_name = ?", [$table, $column]);
                        if (!$meta || $meta->data_type !== 'numeric' || (int)$meta->numeric_precision !== 15 || (int)$meta->numeric_scale !== 2 || $meta->is_nullable !== 'YES' || $meta->column_default !== null) throw new RuntimeException('Unexpected legacy amount schema: '.$table.'.'.$column);
                        $dependencies = DB::selectOne("SELECT count(*) AS total FROM pg_depend d JOIN pg_attribute a ON a.attrelid = d.refobjid AND a.attnum = d.refobjsubid WHERE a.attrelid = ?::regclass AND a.attname = ?", [$table, $column]);
                        if ((int)$dependencies->total > 0) throw new RuntimeException('Legacy amount dependency: '.$table.'.'.$column);
                    }
                    if (DB::table($table)->whereNotNull($column)->exists()) throw new RuntimeException('Non-null legacy amount blocks removal: '.$table.'.'.$column);
                }
            }
            $keys = array_merge(...array_values($legacy));
            $pending = DB::table('revisions')->where('revision_status', 'requested')->get(['proposed_values', 'original_data', 'revised_data']);
            foreach ($pending as $revision) {
                foreach ($keys as $key) {
                    if (str_contains($revision->original_data ?? '', '"'.$key.'"') || str_contains($revision->revised_data ?? '', '"'.$key.'"') || str_contains($revision->proposed_values ?? '', '"'.$key.'"')) throw new RuntimeException('Pending legacy Revision blocks removal.');
                }
            }
            foreach ($legacy as $table => $columns) {
                Schema::table($table, function (Blueprint $blueprint) use ($columns, $table) {
                    $blueprint->decimal('tp_finding_total_amount', 15, 2)->nullable();
                    $blueprint->decimal('non_tp_finding_total_amount', 15, 2)->nullable();
                    if ($table === 'sphp_records') {
                        $blueprint->string('response_number', 255)->nullable();
                        $blueprint->date('response_date')->nullable();
                    }
                    $blueprint->dropColumn($columns);
                });
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Automatic rollback refused: preserve new amounts and response metadata. Structural reversal is not data recovery.');
    }
};
