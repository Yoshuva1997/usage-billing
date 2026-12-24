<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UsageEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['customer_id', 'idempotency_key', 'usage_date', 'units'];

    protected function casts(): array
    {
        return ['units' => 'integer'];
    }
}
