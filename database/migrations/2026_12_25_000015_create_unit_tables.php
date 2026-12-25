<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::create('unit_cycles', function (Blueprint $table) {
      $table->id();
      $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
      $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
      $table->date('cycle_start');
      // UNSIGNED: the database rejects any update that would make a counter negative.
      $table->unsignedInteger('consumed_units')->default(0);
      $table->unsignedInteger('held_units')->default(0);
      $table->timestamps();

      $table->unique(['subscription_id', 'cycle_start'], 'unit_cycles_one_per_month');
    });

    Schema::create('unit_reservations', function (Blueprint $table) {
      $table->id();
      $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
      $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
      $table->foreignId('unit_cycle_id')->constrained('unit_cycles')->restrictOnDelete();
      $table->string('idempotency_key', 100);
      $table->string('metric', 50);
      $table->unsignedInteger('units');
      $table->string('status', 20)->default('pending'); // pending, committed, released
      $table->json('result')->nullable();
      $table->text('error')->nullable();
      $table->timestamps();

      $table->unique(['merchant_id', 'idempotency_key'], 'unit_reservations_idempotency');
      $table->index(['status', 'created_at'], 'unit_reservations_status_created');
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('unit_reservations');
    Schema::dropIfExists('unit_cycles');
  }
};
