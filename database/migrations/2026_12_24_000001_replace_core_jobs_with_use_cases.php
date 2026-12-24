<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('primary_use_case_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->index(['primary_use_case_id', 'approved', 'is_published', 'created_at'], 'products_use_case_public_idx');
        });

        $types = DB::table('types')->whereIn('name', ['Use Case', 'Use Cases'])->pluck('id');
        $cases = DB::table('category_types')->whereIn('type_id', $types)->select('category_id');
        $jobs = DB::table('core_jobs')->get()->keyBy('id');
        $converted = [];
        DB::table('products')->select('id', 'primary_core_job_id')->chunkById(500, function ($products) use ($cases, $jobs, $types, &$converted) {
            $links = DB::table('category_product as cp')->join('categories as c', 'c.id', '=', 'cp.category_id')
                ->whereIn('cp.product_id', $products->pluck('id'))->whereIn('cp.category_id', $cases)
                ->orderBy('cp.id')->get(['cp.product_id', 'c.id', 'c.name', 'c.slug'])->groupBy('product_id');
            $updates = [];
            foreach ($products as $product) {
                $attached = $links->get($product->id, collect());
                $job = $jobs->get($product->primary_core_job_id);
                $id = $attached->first(fn ($case) => $job && ($case->slug === $job->slug || $case->name === $job->name))?->id
                    ?? $attached->first()?->id;
                if (! $id && $job) {
                    $id = $converted[$job->id] ??= $this->convertJob($job, $types);
                    DB::table('category_product')->insertOrIgnore(['product_id' => $product->id, 'category_id' => $id]);
                }
                if ($id) {
                    $updates[$id][] = $product->id;
                }
            }
            foreach ($updates as $id => $ids) {
                DB::table('products')->whereIn('id', $ids)->update(['primary_use_case_id' => $id]);
            }
        });

        (require __DIR__.'/2026_12_05_000001_add_core_jobs_to_products.php')->down();
    }

    private function convertJob(object $job, $types): int
    {
        if ($types->isEmpty()) {
            $types->push(DB::table('types')->insertGetId(['name' => 'Use Case']));
        }
        $id = DB::table('categories')->where('name', $job->name)->orWhere('slug', $job->slug)->value('id')
            ?? DB::table('categories')->insertGetId([
                'name' => $job->name, 'slug' => $job->slug, 'description' => $job->definition,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        if (! DB::table('category_types')->where('category_id', $id)->whereIn('type_id', $types)->exists()) {
            DB::table('category_types')->insert(['category_id' => $id, 'type_id' => $types->first()]);
        }

        return $id;
    }

    public function down(): void
    {
        (require __DIR__.'/2026_12_05_000001_add_core_jobs_to_products.php')->up();
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['primary_use_case_id']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_use_case_public_idx');
            $table->dropColumn('primary_use_case_id');
        });
    }
};
