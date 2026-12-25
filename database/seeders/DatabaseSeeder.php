<?php

namespace Database\Seeders;

use App\Billing\SubscriptionManager;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;
use App\Usage\UsageAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Four merchants with usage from the start of last month until today. Last month is left
 * uninvoiced so that billing:run has something to do.
 */
class DatabaseSeeder extends Seeder
{
    private CarbonImmutable $lastMonth;

    private CarbonImmutable $thisMonth;

    public function __construct(private SubscriptionManager $subscriptions, private UsageAggregator $aggregator)
    {
        $this->thisMonth = today()->toImmutable()->startOfMonth();
        $this->lastMonth = $this->thisMonth->subMonth();
    }

    public function run(): void
    {
        mt_srand(7);

        // A mix of everything: monthly and yearly plans, late joiners, two churn risks.
        $acme = $this->merchant('Acme Corp', 'acme-demo-key');
        $starter = $this->plan($acme, 'Starter', 'monthly', 99_900, 10_000, 250_000);
        $growth = $this->plan($acme, 'Growth', 'monthly', 499_900, 40_000, 120_000);
        $scale = $this->plan($acme, 'Scale', 'yearly', 9_999_900, 1_000_000, 80_000);
        $this->customer($growth, 'Beta Retail Pvt Ltd', 1, 1500, 1650);
        $this->customer($growth, 'Craft Foods Co.', 1, 1300, 1350);
        $this->customer($growth, 'Delta Mart', 12, 1100, 1200);
        $this->customer($growth, 'Nova Traders', 1, 1400, 530);
        $this->customer($starter, 'QuickMart', 1, 400, 180);
        $zenith = $this->customer($starter, 'Zenith Labs', 1, 420, 900);
        $this->customer($starter, 'Orchid Travels', 18, 150, 190);
        $this->customer($scale, 'Bluepeak Logistics', 1, 2600, 2900);
        $this->subscriptions->changePlan($zenith, $growth, $this->lastMonth->addDays(15));

        // Heavy overage: every customer goes past the allowance.
        $globex = $this->merchant('Globex', 'globex-demo-key');
        $basic = $this->plan($globex, 'Basic', 'monthly', 50_000, 1_000, 1_000_000);
        $this->customer($basic, 'Initech', 1, 60, 90);
        $this->customer($basic, 'Hooli', 1, 80, 120);
        $this->customer($basic, 'Maple Stores', 10, 50, 70);

        // Losing customers: most of them are churn risks.
        $sunrise = $this->merchant('Sunrise Telecom', 'sunrise-demo-key');
        $talk = $this->plan($sunrise, 'Talk', 'monthly', 199_900, 20_000, 100_000);
        $this->customer($talk, 'Lotus Clinics', 1, 600, 100);
        $this->customer($talk, 'Metro Cabs', 1, 500, 200);
        $this->customer($talk, 'Pearl Hotels', 1, 700, 250);
        $this->customer($talk, 'Riverside School', 1, 300, 310);

        // New merchant: joined this month, one customer has not sent anything yet.
        $fresh = $this->merchant('Fresh Start Foods', 'fresh-demo-key');
        $trial = $this->plan($fresh, 'Trial', 'monthly', 0, 500, 200_000);
        $this->customer($trial, 'Corner Bakery', null, 0, 15);
        $this->customer($trial, 'Green Basket', null, 0, 0);

        foreach (Subscription::all() as $subscription) {
            $this->aggregator->aggregate([$subscription->customer_id], $this->lastMonth, today());
            $this->subscriptions->openCyclesUntil($subscription, today()->toImmutable());
        }
    }

    private function merchant(string $name, string $key): Merchant
    {
        return Merchant::create(['name' => $name, 'api_key_hash' => Merchant::hashKey($key)]);
    }

    private function plan(Merchant $merchant, string $name, string $cycle, int $paise, int $units, int $rateMicros): Plan
    {
        return $merchant->plans()->create([
            'name' => $name,
            'billing_cycle' => $cycle,
            'base_price_paise' => $paise,
            'included_units' => $units,
            'overage_rate_micros' => $rateMicros,
        ]);
    }

    /**
     * @param  int|null  $joinDay  day of last month, or null to join on the 1st of this month
     * @param  int  $before  average units a day last month
     * @param  int  $after  average units a day this month
     */
    private function customer(Plan $plan, string $name, ?int $joinDay, int $before, int $after): Subscription
    {
        $start = $joinDay ? $this->lastMonth->addDays($joinDay - 1) : $this->thisMonth;
        $customer = Merchant::findOrFail($plan->merchant_id)->customers()->create([
            'name' => $name,
            'email' => str($name)->slug().'@example.com',
        ]);

        $events = [];
        for ($day = $start; $day->lte(today()); $day = $day->addDay()) {
            $daily = $day->lt($this->thisMonth) ? $before : $after;
            foreach ($daily ? range(1, 4) : [] as $n) {
                $events[] = [
                    'customer_id' => $customer->id,
                    'idempotency_key' => "seed-{$day->toDateString()}-{$n}",
                    'usage_date' => $day->toDateString(),
                    'units' => (int) ($daily / 4 * mt_rand(80, 120) / 100),
                ];
            }
        }
        DB::table('usage_events')->insert($events);

        return $this->subscriptions->subscribe($customer, $plan, $start);
    }
}
