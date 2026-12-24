<?php

namespace Database\Seeders;

use App\Billing\SubscriptionManager;
use App\Models\Merchant;
use App\Usage\UsageAggregator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Two merchants with usage from the start of last month until today. Last month is left
 * uninvoiced so that billing:run has something to do.
 */
class DatabaseSeeder extends Seeder
{
    public function run(SubscriptionManager $subscriptions, UsageAggregator $aggregator): void
    {
        mt_srand(7);

        $lastMonth = today()->toImmutable()->startOfMonth()->subMonth();
        $thisMonth = today()->toImmutable()->startOfMonth();

        $acme = Merchant::create(['name' => 'Acme Corp', 'api_key_hash' => Merchant::hashKey('acme-demo-key')]);
        $starter = $acme->plans()->create(['name' => 'Starter', 'billing_cycle' => 'monthly', 'base_price_paise' => 99_900, 'included_units' => 10_000, 'overage_rate_micros' => 250_000]);
        $growth = $acme->plans()->create(['name' => 'Growth', 'billing_cycle' => 'monthly', 'base_price_paise' => 499_900, 'included_units' => 40_000, 'overage_rate_micros' => 120_000]);
        $annual = $acme->plans()->create(['name' => 'Scale', 'billing_cycle' => 'yearly', 'base_price_paise' => 9_999_900, 'included_units' => 1_000_000, 'overage_rate_micros' => 80_000]);

        // name, plan, day of last month they joined, daily units last month, daily units this month
        $customers = [
            ['Beta Retail Pvt Ltd', $growth, 1, 1500, 1650],
            ['Craft Foods Co.', $growth, 1, 1300, 1350],
            ['Delta Mart', $growth, 12, 1100, 1200],
            ['Nova Traders', $growth, 1, 1400, 530],
            ['QuickMart', $starter, 1, 400, 180],
            ['Zenith Labs', $starter, 1, 420, 900],
            ['Orchid Travels', $starter, 18, 150, 190],
            ['Bluepeak Logistics', $annual, 1, 2600, 2900],
        ];

        foreach ($customers as $i => [$name, $plan, $joinDay, $before, $after]) {
            $customer = $acme->customers()->create(['name' => $name, 'email' => "billing{$i}@example.com"]);
            $start = $lastMonth->addDays($joinDay - 1);
            $subscription = $subscriptions->subscribe($customer, $plan, $start);

            // Zenith upgraded part way through last month, so its invoice has two lines.
            if ($name === 'Zenith Labs') {
                $subscriptions->changePlan($subscription, $growth, $lastMonth->addDays(15));
            }

            $events = [];
            for ($day = $start; $day->lte(today()); $day = $day->addDay()) {
                $daily = $day->lt($thisMonth) ? $before : $after;
                foreach (range(1, 4) as $n) {
                    $events[] = [
                        'customer_id' => $customer->id,
                        'idempotency_key' => "seed-{$day->toDateString()}-{$n}",
                        'usage_date' => $day->toDateString(),
                        'units' => (int) ($daily / 4 * mt_rand(80, 120) / 100),
                    ];
                }
            }
            foreach (array_chunk($events, 1000) as $chunk) {
                DB::table('usage_events')->insert($chunk);
            }

            $aggregator->aggregate([$customer->id], $lastMonth, today());
            $subscriptions->openCyclesUntil($subscription, today()->toImmutable());
        }

        $other = Merchant::create(['name' => 'Globex', 'api_key_hash' => Merchant::hashKey('globex-demo-key')]);
        $plan = $other->plans()->create(['name' => 'Basic', 'billing_cycle' => 'monthly', 'base_price_paise' => 50_000, 'included_units' => 1_000, 'overage_rate_micros' => 1_000_000]);
        $customer = $other->customers()->create(['name' => 'Initech', 'email' => 'accounts@example.com']);
        $subscriptions->subscribe($customer, $plan, $thisMonth);
    }
}
