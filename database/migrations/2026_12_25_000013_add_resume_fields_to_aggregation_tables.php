<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::table('usage_aggregation_runs', function (Blueprint $table) {
      // Receive-time cutoff for this aggregation cycle. Retries reuse it.
      $table->dateTime('cutoff_at', 6)->nullable()->after('usage_date');
    });

    Schema::table('usage_aggregation_chunks', function (Blueprint $table) {
      // Cursor for keyset paging: (occurred_at, id) of the chunk's last event.
      $table->dateTime('last_occurred_at', 6)->nullable()->after('last_event_id');
    });
  }

  public function down(): void
  {
    Schema::table('usage_aggregation_chunks', function (Blueprint $table) {
      $table->dropColumn('last_occurred_at');
    });

    Schema::table('usage_aggregation_runs', function (Blueprint $table) {
      $table->dropColumn('cutoff_at');
    });
  }
};
