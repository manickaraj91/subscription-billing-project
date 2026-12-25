<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
  public function up(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->string('role', 20)->default('merchant_admin')->after('email');
      $table->foreignId('customer_id')
        ->nullable()
        ->after('merchant_id')
        ->constrained('customers')
        ->nullOnDelete();
      $table->index(['merchant_id', 'role'], 'users_merchant_role');
    });
  }

  public function down(): void
  {
    Schema::table('users', function (Blueprint $table) {
      $table->dropIndex('users_merchant_role');
      $table->dropConstrainedForeignId('customer_id');
      $table->dropColumn('role');
    });
  }
};
