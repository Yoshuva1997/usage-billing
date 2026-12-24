<?php

namespace App\Billing;

use App\Models\Plan;
use Illuminate\Support\Facades\Cache;

class PlanCatalog
{
    /** @return array<int, array<string, mixed>> Plans of one merchant, keyed by plan id. */
    public function forMerchant(int $merchantId): array
    {
        return Cache::remember(
            $this->key($merchantId),
            config('billing.plan_cache_ttl'),
            fn () => Plan::where('merchant_id', $merchantId)->orderBy('id')->get()->keyBy('id')->toArray(),
        );
    }

    public function forget(int $merchantId): void
    {
        Cache::forget($this->key($merchantId));
    }

    private function key(int $merchantId): string
    {
        return "merchant:{$merchantId}:plans";
    }
}
