<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::create('subscriptions', function (Blueprint $table) {
      $table->id();
      $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
      $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
      $table->string('status', 20)->default('active');
      $table->dateTime('started_at', 6);
      $table->dateTime('ended_at', 6)->nullable();

      // Generated column: equals customer_id while active, NULL otherwise.
      // A UNIQUE index ignores NULLs, so a customer can have many cancelled
      // subscriptions but only one active one. The database enforces this.
      $table->unsignedBigInteger('active_customer_key')
        ->nullable()
        ->storedAs("CASE WHEN status = 'active' THEN customer_id END");

      $table->timestamps();

      $table->unique('active_customer_key', 'subscriptions_one_active_per_customer');
      $table->index(['merchant_id', 'status']);
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('subscriptions');
  }
};
