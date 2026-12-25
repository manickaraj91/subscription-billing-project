<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    // Drop the image-edit tables from migration 000015, children first.
    Schema::dropIfExists('unit_reservations');
    Schema::dropIfExists('unit_cycles');

    Schema::create('unit_cycles', function (Blueprint $table) {
      $table->id();
      $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
      $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
      // Start date of this renewal period, anchored to the subscription's start day.
      $table->date('cycle_start');
      // Snapshot of the current plan's allowance, refreshed on each call.
      $table->unsignedInteger('included_units')->default(0);
      // UNSIGNED: the database rejects any update that would push a counter below zero.
      $table->unsignedInteger('consumed_units')->default(0);
      $table->unsignedInteger('held_units')->default(0);
      $table->timestamps();

      $table->unique(['subscription_id', 'cycle_start'], 'unit_cycles_one_per_renewal');
    });

    Schema::create('unit_transactions', function (Blueprint $table) {
      $table->id();
      $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
      $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
      $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
      $table->foreignId('unit_cycle_id')->nullable()->constrained('unit_cycles')->nullOnDelete();
      $table->string('plan_code', 50)->nullable();
      $table->string('endpoint', 150);
      // 0 for rejected attempts.
      $table->unsignedInteger('units')->default(0);
      $table->unsignedInteger('remaining_units')->nullable();
      $table->string('status', 20); // pending, success, failed, rejected
      $table->string('error', 500)->nullable();
      $table->timestamps();

      $table->index(['customer_id', 'created_at'], 'unit_tx_customer_time');
      $table->index(['status', 'created_at'], 'unit_tx_status_time');
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('unit_transactions');
    Schema::dropIfExists('unit_cycles');
  }
};
