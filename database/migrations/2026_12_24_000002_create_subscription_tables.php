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
            $table->foreignId('customer_id')->unique()->constrained();
            $table->date('started_on');
            // Usage on or before this date is already invoiced and is closed.
            $table->date('billed_through')->nullable();
        });

        // Which plan applied on which days. A plan change closes one row and opens the next.
        Schema::create('subscription_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained();
            $table->foreignId('plan_id')->constrained();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();

            $table->unique(['subscription_id', 'starts_on']);
        });

        Schema::create('billing_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->date('invoiced_on')->nullable();

            $table->unique(['subscription_id', 'starts_on']);
            $table->index(['invoiced_on', 'ends_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_cycles');
        Schema::dropIfExists('subscription_periods');
        Schema::dropIfExists('subscriptions');
    }
};
