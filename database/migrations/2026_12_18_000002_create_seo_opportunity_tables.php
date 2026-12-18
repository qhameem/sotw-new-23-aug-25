<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_logs', function (Blueprint $table) {
            $table->unsignedSmallInteger('result_count')->nullable();
            $table->string('seo_term')->nullable();
            $table->index(['created_at', 'seo_term']);
        });
        Schema::create('seo_catalog_checks', function (Blueprint $table) {
            $table->string('term')->primary();
            $table->boolean('has_results');
            $table->boolean('missing_product');
            $table->timestamp('checked_at');
        });
        Schema::create('seo_search_queries', function (Blueprint $table) {
            $table->string('term')->primary();
            $table->unsignedBigInteger('clicks');
            $table->unsignedBigInteger('impressions');
            $table->decimal('position', 10, 2)->nullable();
        });
        Schema::create('seo_search_imports', function (Blueprint $table) {
            $table->id();
            $table->string('source');
            $table->string('property');
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedInteger('query_count');
            $table->timestamp('imported_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_search_imports');
        Schema::dropIfExists('seo_search_queries');
        Schema::dropIfExists('seo_catalog_checks');
        Schema::table('search_logs', function (Blueprint $table) {
            $table->dropIndex(['created_at', 'seo_term']);
            $table->dropColumn(['result_count', 'seo_term']);
        });
    }
};
