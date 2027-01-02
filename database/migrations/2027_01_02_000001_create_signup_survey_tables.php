<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_sources', function (Blueprint $table) {
            $table->id();
            $table->string('label', 60)->unique();
            $table->unsignedInteger('position');
            $table->boolean('active')->default(true);
            $table->boolean('is_other')->default(false);
        });

        foreach (['Google or other search', 'ChatGPT or other AI', 'Reddit', 'X (Twitter)', 'LinkedIn', 'Facebook', 'YouTube', 'Friend or colleague', 'Blog or newsletter', 'Software directory', 'Other'] as $index => $label) {
            DB::table('signup_sources')->insert(['label' => $label, 'position' => ($index + 1) * 10, 'is_other' => $label === 'Other']);
        }

        Schema::create('signup_surveys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('source_id')->nullable()->constrained('signup_sources');
            $table->string('source_label', 60)->nullable();
            $table->string('detail', 150)->nullable();
            $table->json('attribution')->nullable();
            $table->timestamp('shown_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_surveys');
        Schema::dropIfExists('signup_sources');
    }
};
