<?php

namespace App\Enums;

use Carbon\CarbonImmutable;

enum BillingCadence: string
{
    case Monthly = 'monthly';
    case Yearly = 'yearly';

    public function endOfPeriod(CarbonImmutable $date): CarbonImmutable
    {
        return match ($this) {
            self::Monthly => $date->endOfMonth()->startOfDay(),
            self::Yearly => $date->endOfYear()->startOfDay(),
        };
    }

    public function daysInPeriod(CarbonImmutable $date): int
    {
        return match ($this) {
            self::Monthly => $date->daysInMonth,
            self::Yearly => $date->daysInYear,
        };
    }
}
