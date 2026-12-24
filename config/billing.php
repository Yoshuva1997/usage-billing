<?php

return [
    // Late events are accepted this many days back. The hourly aggregation
    // re-reads the same window, so the two must stay in step.
    'late_usage_days' => 3,

    'usage_rate_limit' => (int) env('USAGE_RATE_LIMIT', 120),

    'plan_cache_ttl' => 600,

    // Customers per aggregation job.
    'aggregation_chunk' => 500,
];
