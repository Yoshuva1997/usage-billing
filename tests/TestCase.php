<?php

namespace Tests;

use App\Billing\SubscriptionManager;
use App\Models\Customer;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function merchant(string $key = 'test-key'): Merchant
    {
        return Merchant::factory()->create(['api_key_hash' => Merchant::hashKey($key)]);
    }

    protected function subscribe(Plan $plan, string $on, ?Customer $customer = null): Subscription
    {
        $customer ??= Customer::factory()->create(['merchant_id' => $plan->merchant_id]);

        return app(SubscriptionManager::class)->subscribe($customer, $plan, CarbonImmutable::parse($on));
    }

    protected function changePlan(Subscription $subscription, Plan $plan, string $on): void
    {
        app(SubscriptionManager::class)->changePlan($subscription, $plan, CarbonImmutable::parse($on));
    }

    protected function usage(Subscription $subscription, string $date, int $units): void
    {
        DB::table('usage_events')->insert([
            'customer_id' => $subscription->customer_id,
            'idempotency_key' => fake()->unique()->uuid(),
            'usage_date' => $date,
            'units' => $units,
        ]);
    }
}
