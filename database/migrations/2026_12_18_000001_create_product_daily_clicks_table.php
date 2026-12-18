<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_daily_clicks', function (Blueprint $table) {
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->date('click_date');
            $table->unsignedInteger('clicks');
            $table->primary(['product_id', 'click_date']);
            $table->index(['click_date', 'clicks', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_daily_clicks');
    }
};
