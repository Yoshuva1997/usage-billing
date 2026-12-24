<?php

namespace App\Billing;

use App\Enums\BillingCadence;
use App\Models\Merchant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Reads daily totals only, never the raw events. */
class MerchantDashboard
{
    public function __construct(
        private CycleUsage $cycleUsage,
        private BillingCalculator $calculator,
        private PlanCatalog $catalog,
    ) {}

    public function build(Merchant $merchant): array
    {
        $today = today()->toImmutable();
        $plans = $this->catalog->forMerchant($merchant->id);
        $segments = $this->cycleUsage->currentForMerchant($merchant->id);

        $charges = $segments->map(function (CycleSegment $segment) use ($plans, $today) {
            $plan = $plans[$segment->planId];

            return [
                'customer_id' => $segment->customerId,
                'used' => $segment->units,
                'charge' => $this->calculator->charge(
                    $plan,
                    $segment->days(),
                    BillingCadence::from($plan['billing_cycle'])->daysInPeriod($segment->cycleStart),
                    $segment->projectedUnits($today),
                ),
            ];
        });

        return [
            'merchant' => ['id' => $merchant->id, 'name' => $merchant->name],
            'current_cycle_usage' => [
                'used_units' => $charges->sum('used'),
                'included_units' => $charges->sum(fn (array $row) => $row['charge']->includedUnits),
            ],
            'projected_overage_revenue_paise' => $charges->sum(fn (array $row) => $row['charge']->overagePaise),
            'active_plans' => $this->activePlans($segments, $plans, $today),
            'top_customers' => $this->topCustomers($merchant->id, $charges, $today),
            'churn_risk' => $this->churnRisk($merchant->id, $today),
            'daily_usage' => $this->dailyUsage($merchant->id, $today),
        ];
    }

    private function activePlans(Collection $segments, array $plans, CarbonImmutable $today): array
    {
        return $segments
            ->filter(fn (CycleSegment $segment) => $segment->to->gte($today))
            ->countBy('planId')
            ->sortDesc()
            ->map(fn (int $count, int $planId) => [
                'name' => $plans[$planId]['name'],
                'billing_cycle' => $plans[$planId]['billing_cycle'],
                'subscribers' => $count,
            ])
            ->values()
            ->all();
    }

    private function topCustomers(int $merchantId, Collection $charges, CarbonImmutable $today): array
    {
        $cycles = $charges->groupBy('customer_id');

        return $this->usage($merchantId, $today->startOfMonth(), $today)
            ->groupBy('cu.id', 'cu.name')
            ->select('cu.id', 'cu.name')
            ->selectRaw('sum(d.units) as units')
            ->orderByDesc('units')
            ->orderBy('cu.id')
            ->limit(5)
            ->get()
            ->map(function (object $row) use ($cycles) {
                $cycle = $cycles->get($row->id, collect());
                $included = $cycle->sum(fn (array $c) => $c['charge']->includedUnits);

                return [
                    'customer_id' => (int) $row->id,
                    'name' => $row->name,
                    'units_this_month' => (int) $row->units,
                    'allowance_used_percent' => $included > 0 ? round($cycle->sum('used') / $included * 100, 1) : null,
                ];
            })
            ->all();
    }

    /**
     * Compares the finished days of this month with the same days of last month. Using all of
     * last month would flag nearly everyone in the first weeks. On the 1st, "yesterday" makes
     * this a comparison of the last two whole months.
     */
    private function churnRisk(int $merchantId, CarbonImmutable $today): array
    {
        $end = $today->subDay();
        $start = $end->startOfMonth();
        $previousStart = $start->subMonth();
        $previousEnd = $end->isLastOfMonth() ? $previousStart->endOfMonth() : $end->subMonthNoOverflow();

        return $this->usage($merchantId, $previousStart, $end)
            ->groupBy('cu.id', 'cu.name')
            ->select('cu.id', 'cu.name')
            ->selectRaw('sum(case when d.usage_date >= ? then d.units else 0 end) as current_units', [$start->toDateString()])
            ->selectRaw('sum(case when d.usage_date <= ? then d.units else 0 end) as previous_units', [$previousEnd->toDateString()])
            ->get()
            ->filter(fn (object $row) => $row->current_units * 2 < $row->previous_units)
            ->map(fn (object $row) => [
                'customer_id' => (int) $row->id,
                'name' => $row->name,
                'previous_units' => (int) $row->previous_units,
                'current_units' => (int) $row->current_units,
                'drop_percent' => round((1 - $row->current_units / $row->previous_units) * 100, 1),
            ])
            ->sortByDesc('drop_percent')
            ->values()
            ->all();
    }

    private function dailyUsage(int $merchantId, CarbonImmutable $today): array
    {
        $from = $today->subDays(29);
        $totals = $this->usage($merchantId, $from, $today)
            ->groupBy('d.usage_date')
            ->selectRaw('d.usage_date, sum(d.units) as units')
            ->pluck('units', 'usage_date');

        return collect(range(0, 29))
            ->map(fn (int $i) => $from->addDays($i)->toDateString())
            ->map(fn (string $date) => ['date' => $date, 'units' => (int) ($totals[$date] ?? 0)])
            ->all();
    }

    private function usage(int $merchantId, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return DB::table('customers as cu')
            ->join('daily_usage as d', 'd.customer_id', '=', 'cu.id')
            ->where('cu.merchant_id', $merchantId)
            ->whereBetween('d.usage_date', [$from->toDateString(), $to->toDateString()]);
    }
}
