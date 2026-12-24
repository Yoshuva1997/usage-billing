<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BillingCycle extends Model
{
    use HasDayDates;

    public $timestamps = false;

    protected $fillable = ['starts_on', 'ends_on', 'invoiced_on'];

    protected function casts(): array
    {
        return [
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'invoiced_on' => 'immutable_date',
        ];
    }

    public function scopeDue(Builder $query): void
    {
        $query->whereNull('invoiced_on')->where('ends_on', '<', today()->toDateString());
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
