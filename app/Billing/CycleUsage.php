<?php

namespace App\Billing;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Splits billing cycles into one segment per plan and sums the daily usage of each.
 */
class CycleUsage
{
    /** @return Collection<int, CycleSegment> */
    public function forCycle(int $cycleId): Collection
    {
        return $this->segments(fn ($query) => $query->where('c.id', $cycleId));
    }

    /** @return Collection<int, CycleSegment> */
    public function currentForMerchant(int $merchantId): Collection
    {
        $today = today()->toDateString();

        return $this->segments(fn ($query) => $query
            ->join('customers as cu', 'cu.id', '=', 's.customer_id')
            ->where('cu.merchant_id', $merchantId)
            ->where('c.starts_on', '<=', $today)
            ->where('c.ends_on', '>=', $today));
    }

    private function segments(Closure $filter): Collection
    {
        return DB::table('billing_cycles as c')
            ->join('subscriptions as s', 's.id', '=', 'c.subscription_id')
            ->join('subscription_periods as p', fn (JoinClause $join) => $join
                ->on('p.subscription_id', '=', 's.id')
                ->on('p.starts_on', '<=', 'c.ends_on')
                ->where(fn ($q) => $q->whereNull('p.ends_on')->orWhereColumn('p.ends_on', '>=', 'c.starts_on')))
            ->leftJoin('daily_usage as d', fn (JoinClause $join) => $join
                ->on('d.customer_id', '=', 's.customer_id')
                ->on('d.usage_date', '>=', 'c.starts_on')
                ->on('d.usage_date', '<=', 'c.ends_on')
                ->on('d.usage_date', '>=', 'p.starts_on')
                ->where(fn ($q) => $q->whereNull('p.ends_on')->orWhereColumn('d.usage_date', '<=', 'p.ends_on')))
            ->tap($filter)
            ->groupBy('c.id', 'c.starts_on', 'c.ends_on', 's.customer_id', 'p.id', 'p.plan_id', 'p.starts_on', 'p.ends_on')
            ->orderBy('c.id')
            ->orderBy('p.starts_on')
            ->select('c.id as cycle_id', 'c.starts_on as cycle_start', 'c.ends_on as cycle_end', 's.customer_id', 'p.plan_id', 'p.starts_on', 'p.ends_on')
            ->selectRaw('coalesce(sum(d.units), 0) as units')
            ->selectRaw('coalesce(sum(case when d.usage_date = ? then d.units else 0 end), 0) as units_today', [today()->toDateString()])
            ->get()
            ->map(function (object $row) {
                $cycleStart = CarbonImmutable::parse($row->cycle_start);
                $cycleEnd = CarbonImmutable::parse($row->cycle_end);

                return new CycleSegment(
                    cycleId: (int) $row->cycle_id,
                    customerId: (int) $row->customer_id,
                    planId: (int) $row->plan_id,
                    cycleStart: $cycleStart,
                    from: $cycleStart->max($row->starts_on),
                    to: $row->ends_on ? $cycleEnd->min($row->ends_on) : $cycleEnd,
                    units: (int) $row->units,
                    unitsToday: (int) $row->units_today,
                );
            });
    }
}
