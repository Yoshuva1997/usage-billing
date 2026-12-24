<?php

namespace App\Models;

use DateTimeInterface;

/**
 * For models whose dates are whole days. Without this, SQLite stores "2026-06-01 00:00:00",
 * which does not match "2026-06-01" in a query.
 */
trait HasDayDates
{
    public function getDateFormat(): string
    {
        return 'Y-m-d';
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }
}
