<?php

namespace App\Billing;

use App\Models\BillingCycle;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SubscriptionManager
{
    public function subscribe(Customer $customer, Plan $plan, CarbonImmutable $on): Subscription
    {
        return DB::transaction(function () use ($customer, $plan, $on) {
            $subscription = $customer->subscription()->create(['started_on' => $on]);
            $subscription->periods()->create(['plan_id' => $plan->id, 'starts_on' => $on]);
            $subscription->cycles()->create([
                'starts_on' => $on,
                'ends_on' => $plan->billing_cycle->endOfPeriod($on),
            ]);

            return $subscription;
        });
    }

    /** The new plan applies to the whole of $on. */
    public function changePlan(Subscription $subscription, Plan $plan, CarbonImmutable $on): void
    {
        DB::transaction(function () use ($subscription, $plan, $on) {
            $subscription = Subscription::lockForUpdate()->findOrFail($subscription->id);
            $cycle = $this->openCyclesUntil($subscription, $on);
            $period = $subscription->currentPeriod();
            $oldPlan = $period->plan;

            if ($oldPlan->is($plan)) {
                throw ValidationException::withMessages(['plan_id' => 'The customer is already on this plan.']);
            }

            if ($period->starts_on->equalTo($on)) {
                $period->update(['plan_id' => $plan->id]);
            } else {
                $period->update(['ends_on' => $on->subDay()]);
                $subscription->periods()->create(['plan_id' => $plan->id, 'starts_on' => $on]);
            }

            if ($oldPlan->billing_cycle === $plan->billing_cycle) {
                return;
            }

            // Monthly and yearly plans cannot share a cycle, so the current one stops here.
            $newEnd = $plan->billing_cycle->endOfPeriod($on);

            if ($cycle->starts_on->equalTo($on)) {
                $cycle->update(['ends_on' => $newEnd]);
            } else {
                $cycle->update(['ends_on' => $on->subDay()]);
                $subscription->cycles()->create(['starts_on' => $on, 'ends_on' => $newEnd]);
            }
        });
    }

    /** Opens any missing cycles up to the one containing $date, and returns that one. */
    public function openCyclesUntil(Subscription $subscription, CarbonImmutable $date): BillingCycle
    {
        $cycle = $subscription->cycles()->orderByDesc('starts_on')->firstOrFail();

        while ($cycle->ends_on->lt($date)) {
            $start = $cycle->ends_on->addDay();
            $cycle = $subscription->cycles()->create([
                'starts_on' => $start,
                'ends_on' => $subscription->currentPeriod()->plan->billing_cycle->endOfPeriod($start),
            ]);
        }

        return $cycle;
    }
}
