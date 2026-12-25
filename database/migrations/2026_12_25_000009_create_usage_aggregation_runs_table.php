<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_aggregation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->date('usage_date');
            $table->string('status', 20)->default('pending'); // pending, running, completed, failed
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedInteger('last_chunk_index')->nullable();
            $table->dateTime('started_at', 6)->nullable();
            $table->dateTime('finished_at', 6)->nullable();
            $table->text('error')->nullable();
            $table->timestamps();

            // One run per merchant per day. A retry reuses this row instead of creating another one.
            $table->unique(['merchant_id', 'usage_date'], 'aggregation_runs_one_per_day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_aggregation_runs');
    }
};