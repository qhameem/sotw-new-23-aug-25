<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_issues', function (Blueprint $table) {
            $table->id();
            $table->date('week')->unique();
            $table->json('candidates');
            $table->json('content');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('campaign_id')->nullable()->unique();
            $table->timestamp('sent_at')->nullable()->index();
            $table->timestamp('synced_at')->nullable();
            $table->json('report')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_issues');
    }
};
