<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_cycle_id')->unique()->constrained();
            $table->unsignedBigInteger('base_paise');
            $table->unsignedBigInteger('overage_paise');
            $table->unsignedBigInteger('total_paise');
            $table->timestamps();
        });

        // Plan terms are copied here so later price edits cannot alter an issued invoice.
        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained();
            $table->foreignId('plan_id')->constrained();
            $table->string('plan_name');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('days');
            $table->unsignedSmallInteger('days_in_period');
            $table->unsignedBigInteger('base_price_paise');
            $table->unsignedBigInteger('overage_rate_micros');
            $table->unsignedBigInteger('included_units');
            $table->unsignedBigInteger('used_units');
            $table->unsignedBigInteger('overage_units');
            $table->unsignedBigInteger('base_paise');
            $table->unsignedBigInteger('overage_paise');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
    }
};
