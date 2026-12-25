<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daily_usage_aggregates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->date('usage_date');
            $table->string('metric', 50);
            $table->unsignedBigInteger('total_quantity')->default(0);
            $table->unsignedInteger('event_count')->default(0);
            $table->timestamps();

            // One row per customer, day and metric. Writes replace the row; they never create a second one.
            $table->unique(
                ['merchant_id', 'customer_id', 'usage_date', 'metric'],
                'daily_usage_one_row_per_key'
            );
            $table->index(['merchant_id', 'usage_date'], 'daily_usage_merchant_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_usage_aggregates');
    }
};