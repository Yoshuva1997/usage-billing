<?php

namespace App\Usage;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class UsageAggregator
{
    /**
     * Rebuilds the daily totals from the raw events. Totals are replaced, not added to,
     * so running it twice gives the same result.
     *
     * @param  list<int>  $customerIds
     */
    public function aggregate(array $customerIds, CarbonInterface $from, CarbonInterface $to): void
    {
        DB::table('usage_events')
            ->whereIn('customer_id', $customerIds)
            ->whereBetween('usage_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('customer_id', 'usage_date')
            ->select('customer_id', 'usage_date')
            ->selectRaw('sum(units) as units')
            ->get()
            ->map(fn (object $row) => (array) $row)
            ->chunk(1000)
            ->each(fn ($rows) => DB::table('daily_usage')->upsert(
                $rows->values()->all(), ['customer_id', 'usage_date'], ['units'],
            ));
    }
}
