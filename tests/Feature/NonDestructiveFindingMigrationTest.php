<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NonDestructiveFindingMigrationTest extends TestCase
{
    public function test_pending_migration_preserves_historical_values_and_records_success(): void
    {
        $legacy = [
            'sphp_records' => ['royalty_finding', 'service_finding', 'other_finding'],
            'skp_records' => ['royalty_correction', 'service_correction', 'other_correction'],
        ];
        $before = [];
        foreach ($legacy as $table => $keys) {
            Schema::create($table, function (Blueprint $schema) use ($keys) {
                $schema->id();
                foreach ($keys as $key) $schema->decimal($key, 15, 2)->nullable();
                $schema->text('notes')->nullable();
                $schema->softDeletes();
            });
            foreach ([null, 0, 123.45, -67.89] as $index => $value) {
                DB::table($table)->insert(array_fill_keys($keys, $value) + [
                    'notes' => 'Synthetic preserved note '.$index,
                    'deleted_at' => $index === 3 ? '2026-12-23 00:00:00' : null,
                ]);
            }
            $before[$table] = DB::table($table)->orderBy('id')->get()->toArray();
        }
        Schema::create('unrelated_fixture', fn (Blueprint $schema) => $schema->string('value'));
        DB::table('unrelated_fixture')->insert(['value' => 'preserved']);
        $this->assertSame(0, Artisan::call('migrate', [
            '--path' => 'database/migrations/2026_12_23_000001_replace_stage_finding_amounts.php', '--force' => true,
        ]));
        foreach ($legacy as $table => $keys) {
            $this->assertEquals($before[$table], DB::table($table)->orderBy('id')->get(['id', ...$keys, 'notes', 'deleted_at'])->toArray());
            $model = $table === 'sphp_records' ? new \App\Models\SphpRecord() : new \App\Models\SkpRecord();
            $model->setRawAttributes((array) DB::table($table)->where('id', 3)->first());
            foreach ($keys as $key) {
                $this->assertArrayNotHasKey($key, $model->toArray());
                $this->assertNotContains($key, $model->getFillable());
                $service = (new \ReflectionClass(\App\Services\RevisionService::class))->newInstanceWithoutConstructor();
                $method = new \ReflectionMethod($service, 'validateValues');
                try {
                    $method->invoke($service, \App\Config\RevisionFieldConfig::contract($table === 'sphp_records' ? 3 : 4), [$key], [$key => 1]);
                    $this->fail('Retired Revision key was accepted.');
                } catch (\Illuminate\Validation\ValidationException $expected) {
                    $this->assertStringContainsString('Unknown or forbidden', $expected->getMessage());
                }
            }
            $new = ['tp_finding_total_amount', 'non_tp_finding_total_amount'];
            if ($table === 'sphp_records') $new = [...$new, 'response_number', 'response_date'];
            foreach ($new as $name) {
                $column = collect(Schema::getColumns($table))->firstWhere('name', $name);
                $this->assertTrue($column['nullable']);
                $this->assertNull($column['default']);
                $this->assertSame(0, DB::table($table)->whereNotNull($name)->count());
            }
        }
        $this->assertSame('preserved', DB::table('unrelated_fixture')->value('value'));
        $this->assertSame(1, DB::table('migrations')->where('migration', '2026_12_23_000001_replace_stage_finding_amounts')->count());
    }
}
