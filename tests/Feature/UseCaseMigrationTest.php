<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UseCaseMigrationTest extends TestCase
{
    public function test_migration_preserves_assigned_jobs_and_backfills_existing_categories(): void
    {
        config(['database.default' => 'migration_test', 'database.connections.migration_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
        ]]);
        $this->artisan('migrate')->assertSuccessful();
        $migration = require database_path('migrations/2026_12_24_000001_replace_core_jobs_with_use_cases.php');
        $migration->down();
        $job = DB::table('core_jobs')->insertGetId(['name' => 'Schedule meetings', 'slug' => 'schedule-meetings', 'definition' => 'Book meetings']);
        $legacy = Product::factory()->create(['primary_core_job_id' => $job]);
        $existing = Product::factory()->create();
        $case = Category::factory()->create(['name' => 'Summaries']);
        $case->types()->attach(\App\Models\Type::firstOrCreate(['name' => 'Use Case']));
        $existing->categories()->attach($case);

        $migration->up();

        $this->assertSame($case->id, $existing->fresh()->primary_use_case_id);
        $this->assertSame('Schedule meetings', $legacy->fresh()->primaryUseCase->name);
        $this->assertTrue($legacy->fresh()->useCases()->contains($legacy->fresh()->primary_use_case_id));
    }
}
