<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('merchants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->char('api_key_hash', 64)->unique();
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('name');
            $table->string('billing_cycle', 10);
            $table->unsignedBigInteger('base_price_paise');
            $table->unsignedBigInteger('included_units');
            // Millionths of a rupee, because per-call rates are often below one paisa.
            $table->unsignedBigInteger('overage_rate_micros');
            $table->timestamps();

            $table->unique(['merchant_id', 'name']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('merchant_id')->constrained();
            $table->string('name');
            $table->string('email');
            $table->timestamps();

            $table->unique(['merchant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('merchants');
    }
};
