<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_aggregation_chunks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('usage_aggregation_runs')->cascadeOnDelete();
            $table->unsignedInteger('chunk_index');
            $table->unsignedBigInteger('first_event_id');
            $table->unsignedBigInteger('last_event_id');
            $table->unsignedInteger('event_count');
            // Partial totals for this chunk: [{customer_id, metric, quantity, events}, ...]
            $table->json('totals');
            $table->dateTime('created_at', 6)->useCurrent();

            // A retried job cannot store the same chunk twice.
            $table->unique(['run_id', 'chunk_index'], 'aggregation_chunks_one_per_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_aggregation_chunks');
    }
};