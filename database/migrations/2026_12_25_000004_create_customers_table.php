<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained('merchants')->cascadeOnDelete();
            // The merchant's own identifier for this customer. We never expose our internal IDs for lookups.
            $table->string('external_id', 100);
            $table->string('name', 150);
            $table->string('email', 191);
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['merchant_id', 'external_id']);
            $table->index(['merchant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};