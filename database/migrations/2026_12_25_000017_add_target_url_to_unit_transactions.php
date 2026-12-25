<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::table('unit_transactions', function (Blueprint $table) {
      // The URL that was submitted for validation. Nullable for rows created before this column existed.
      $table->string('target_url', 2048)->nullable()->after('endpoint');
    });
  }

  public function down(): void
  {
    Schema::table('unit_transactions', function (Blueprint $table) {
      $table->dropColumn('target_url');
    });
  }
};
