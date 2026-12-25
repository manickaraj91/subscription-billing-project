<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::create('invoice_lines', function (Blueprint $table) {
      $table->id();
      $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
      $table->string('line_type', 20); // base_fee, overage
      $table->foreignId('plan_period_id')
        ->nullable()
        ->constrained('subscription_plan_periods')
        ->nullOnDelete();
      $table->string('description', 255);
      $table->date('segment_start');
      $table->date('segment_end');
      $table->unsignedBigInteger('units')->nullable();
      $table->decimal('unit_price', 12, 4)->nullable();
      $table->decimal('amount', 12, 2);
      // Allowance, usage and day counts used in the calculation, for audit.
      $table->json('billing_details')->nullable();
      $table->timestamps();
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('invoice_lines');
  }
};
