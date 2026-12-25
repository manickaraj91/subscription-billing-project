<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_events', function (Blueprint $table) {
            // Narrow, auto-incrementing key: keeps the clustered index compact at millions of rows.
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('event_id', 64);
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('metric', 50);
            $table->unsignedBigInteger('quantity');
            $table->dateTime('occurred_at', 6);
            $table->dateTime('received_at', 6)->useCurrent();

            // Idempotency: the database rejects a second event with the same ID for the same merchant.
            $table->unique(['merchant_id', 'event_id'], 'usage_events_idempotency');

            // Supports chunked aggregation and date-range reads.
            $table->index(['merchant_id', 'occurred_at'], 'usage_events_merchant_occurred');
        });

        DB::statement(
            'ALTER TABLE usage_events ADD CONSTRAINT usage_events_quantity_positive CHECK (quantity > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_events');
    }
};