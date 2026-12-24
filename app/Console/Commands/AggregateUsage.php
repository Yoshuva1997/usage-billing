<?php

namespace App\Console\Commands;

use App\Jobs\AggregateDailyUsage;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class AggregateUsage extends Command
{
    protected $signature = 'usage:aggregate {--from= : First day to rebuild (Y-m-d). Defaults to the late-usage window}';

    protected $description = 'Queue jobs that roll raw usage events up into daily totals';

    public function handle(): int
    {
        $from = $this->option('from')
            ? CarbonImmutable::parse($this->option('from'))
            : today()->subDays(config('billing.late_usage_days'));
        $jobs = 0;

        Customer::has('subscription')->select('id')->chunkById(
            config('billing.aggregation_chunk'),
            function ($customers) use ($from, &$jobs) {
                AggregateDailyUsage::dispatch($customers->modelKeys(), $from->toDateString(), today()->toDateString());
                $jobs++;
            },
        );

        $this->info("Queued {$jobs} aggregation job(s).");

        return self::SUCCESS;
    }
}
