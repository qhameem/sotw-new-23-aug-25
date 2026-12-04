<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('core_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('definition');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('primary_core_job_id')->nullable()->constrained('core_jobs')->nullOnDelete();
            $table->index(['primary_core_job_id', 'approved', 'is_published', 'created_at'], 'products_core_job_public_idx');
            $table->json('core_job_suggestion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['primary_core_job_id']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropIndex('products_core_job_public_idx');
            $table->dropColumn(['primary_core_job_id', 'core_job_suggestion']);
        });

        Schema::dropIfExists('core_jobs');
    }
};
