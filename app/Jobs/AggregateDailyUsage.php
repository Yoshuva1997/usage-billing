<?php

namespace App\Jobs;

use App\Usage\UsageAggregator;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class AggregateDailyUsage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    /** @param list<int> $customerIds */
    public function __construct(
        public array $customerIds,
        public string $from,
        public string $to,
    ) {}

    public function handle(UsageAggregator $aggregator): void
    {
        $aggregator->aggregate(
            $this->customerIds,
            CarbonImmutable::parse($this->from),
            CarbonImmutable::parse($this->to),
        );
    }
}
