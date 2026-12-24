<?php

namespace App\Billing;

use App\Models\BillingCycle;
use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Usage\UsageAggregator;
use Illuminate\Support\Facades\DB;
use LogicException;

class InvoiceGenerator
{
    public function __construct(
        private UsageAggregator $aggregator,
        private CycleUsage $cycleUsage,
        private BillingCalculator $calculator,
        private SubscriptionManager $subscriptions,
    ) {}

    public function generate(BillingCycle $cycle): Invoice
    {
        return DB::transaction(function () use ($cycle) {
            // Must be the first query: it blocks usage writes for this customer, and MySQL
            // takes its read snapshot only after the lock is granted.
            $subscription = Subscription::lockForUpdate()->findOrFail($cycle->subscription_id);
            $cycle->refresh();

            if ($cycle->invoiced_on) {
                return $cycle->invoice;
            }

            if ($cycle->ends_on->gte(today())) {
                throw new LogicException("Billing cycle {$cycle->id} has not ended.");
            }

            // Bill from the raw events, so a missed aggregation run cannot cause a wrong invoice.
            $this->aggregator->aggregate([$subscription->customer_id], $cycle->starts_on, $cycle->ends_on);

            $invoice = $this->createInvoice($cycle);

            $cycle->update(['invoiced_on' => today()]);
            $subscription->update([
                'billed_through' => $cycle->ends_on->max($subscription->billed_through ?? $cycle->ends_on),
            ]);
            $this->subscriptions->openCyclesUntil($subscription, today()->toImmutable());

            return $invoice;
        }, attempts: 3);
    }

    private function createInvoice(BillingCycle $cycle): Invoice
    {
        $segments = $this->cycleUsage->forCycle($cycle->id);
        // Read from the database, not the plan cache: an invoice is permanent.
        $plans = Plan::findMany($segments->pluck('planId'))->keyBy('id');

        $lines = $segments->map(function (CycleSegment $segment) use ($plans) {
            $plan = $plans[$segment->planId];
            $daysInPeriod = $plan->billing_cycle->daysInPeriod($segment->cycleStart);
            $charge = $this->calculator->charge($plan->toArray(), $segment->days(), $daysInPeriod, $segment->units);

            return [
                'plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'starts_on' => $segment->from->toDateString(),
                'ends_on' => $segment->to->toDateString(),
                'days' => $segment->days(),
                'days_in_period' => $daysInPeriod,
                'base_price_paise' => $plan->base_price_paise,
                'overage_rate_micros' => $plan->overage_rate_micros,
                'included_units' => $charge->includedUnits,
                'used_units' => $segment->units,
                'overage_units' => $charge->overageUnits,
                'base_paise' => $charge->basePaise,
                'overage_paise' => $charge->overagePaise,
            ];
        });

        $base = $lines->sum('base_paise');
        $overage = $lines->sum('overage_paise');

        $invoice = $cycle->invoice()->create([
            'base_paise' => $base,
            'overage_paise' => $overage,
            'total_paise' => $base + $overage,
        ]);
        $invoice->lines()->createMany($lines);

        return $invoice;
    }
}
