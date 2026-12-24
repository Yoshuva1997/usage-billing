<?php

namespace App\Models;

use App\Billing\PlanCatalog;
use App\Enums\BillingCadence;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'billing_cycle', 'base_price_paise', 'included_units', 'overage_rate_micros',
    ];

    protected $hidden = ['created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'billing_cycle' => BillingCadence::class,
            'base_price_paise' => 'integer',
            'included_units' => 'integer',
            'overage_rate_micros' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Wait for the commit, or a concurrent reader could put the old price back in the cache.
        $forget = fn (Plan $plan) => DB::afterCommit(
            fn () => app(PlanCatalog::class)->forget($plan->merchant_id)
        );

        static::saved($forget);
        static::deleted($forget);
    }
}
