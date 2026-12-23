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
            $driver = DB::getDriverName();
            if (!in_array($driver, ['pgsql', 'sqlite'], true)) throw new RuntimeException('Unsupported migration guard driver.');
            if ($driver === 'sqlite' && !(app()->environment('testing') && config('database.connections.sqlite.database') === ':memory:')) throw new RuntimeException('SQLite guard is limited to in-memory tests.');
            if ($driver === 'pgsql') {
                DB::statement("SET LOCAL lock_timeout = '5s'");
            }
            foreach (['sphp_records', 'skp_records'] as $table) {
                Schema::table($table, function (Blueprint $blueprint) use ($table) {
                    $blueprint->decimal('tp_finding_total_amount', 15, 2)->nullable();
                    $blueprint->decimal('non_tp_finding_total_amount', 15, 2)->nullable();
                    if ($table === 'sphp_records') {
                        $blueprint->string('response_number', 255)->nullable();
                        $blueprint->date('response_date')->nullable();
                    }
                });
            }
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Automatic rollback refused: preserve new amounts and response metadata. Structural reversal is not data recovery.');
    }
};
