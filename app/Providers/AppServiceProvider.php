<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        RateLimiter::for('usage', fn (Request $request) => Limit::perMinute(config('billing.usage_rate_limit'))
            ->by($request->attributes->get('merchant')->id));
    }
}
