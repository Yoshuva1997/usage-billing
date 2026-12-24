<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use HasDayDates;

    public $timestamps = false;

    protected $fillable = ['customer_id', 'started_on', 'billed_through'];

    protected function casts(): array
    {
        return [
            'started_on' => 'immutable_date',
            'billed_through' => 'immutable_date',
        ];
    }

    public function periods(): HasMany
    {
        return $this->hasMany(SubscriptionPeriod::class);
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(BillingCycle::class);
    }

    public function currentPeriod(): SubscriptionPeriod
    {
        return $this->periods()->whereNull('ends_on')->with('plan')->sole();
    }
}
