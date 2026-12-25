<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->char('currency', 3);
            // DECIMAL, never float. Base price is a whole-currency amount to 2 places.
            $table->decimal('base_price', 12, 2);
            $table->string('billing_interval', 20)->default('monthly');
            $table->unsignedBigInteger('included_units')->default(0);
            // 4 places so fractional per-unit rates such as 0.0375 are possible.
            $table->decimal('overage_unit_price', 12, 4)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['merchant_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};