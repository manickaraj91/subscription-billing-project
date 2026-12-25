<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::create('subscription_plan_periods', function (Blueprint $table) {
      $table->id();
      $table->foreignId('subscription_id')->constrained('subscriptions')->restrictOnDelete();
      $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
      $table->dateTime('effective_from', 6);
      $table->dateTime('effective_to', 6)->nullable();

      // Snapshots: prices at the moment the period began. Later plan edits do not change history.
      $table->char('currency', 3);
      $table->decimal('base_price_snapshot', 12, 2);
      $table->unsignedBigInteger('included_units_snapshot');
      $table->decimal('overage_unit_price_snapshot', 12, 4)->nullable();

      // Generated column: equals subscription_id for the open period, NULL when closed.
      // The unique index guarantees one open period per subscription.
      $table->unsignedBigInteger('open_period_key')
        ->nullable()
        ->storedAs('CASE WHEN effective_to IS NULL THEN subscription_id END');

      $table->dateTime('created_at', 6)->useCurrent();

      $table->unique(['subscription_id', 'effective_from'], 'periods_no_overlap_start');
      $table->unique('open_period_key', 'periods_one_open_per_subscription');
    });

    DB::statement(
      'ALTER TABLE subscription_plan_periods ADD CONSTRAINT periods_valid_range '
        . 'CHECK (effective_to IS NULL OR effective_to > effective_from)'
    );
  }

  public function down(): void
  {
    Schema::dropIfExists('subscription_plan_periods');
  }
};
