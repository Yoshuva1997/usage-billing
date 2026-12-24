<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained();
            $table->string('idempotency_key', 64);
            $table->date('usage_date');
            $table->unsignedInteger('units');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['customer_id', 'idempotency_key']);
            // Covers the aggregation query, so it never touches the row data.
            $table->index(['customer_id', 'usage_date', 'units']);
        });

        Schema::create('daily_usage', function (Blueprint $table) {
            $table->foreignId('customer_id')->constrained();
            $table->date('usage_date');
            $table->unsignedBigInteger('units');

            $table->primary(['customer_id', 'usage_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_usage');
        Schema::dropIfExists('usage_events');
    }
};
