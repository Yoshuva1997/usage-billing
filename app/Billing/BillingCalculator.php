<?php

namespace App\Billing;

/**
 * Charges for one segment: a run of days within a cycle on a single plan.
 * Integer arithmetic only. Money rounds half up to the paisa.
 */
class BillingCalculator
{
    private const MICROS_PER_PAISA = 10_000;

    /** @param array{base_price_paise: int, included_units: int, overage_rate_micros: int} $plan */
    public function charge(array $plan, int $days, int $daysInPeriod, int $usedUnits): SegmentCharge
    {
        // A part unit of allowance goes to the customer.
        $included = intdiv($plan['included_units'] * $days + $daysInPeriod - 1, $daysInPeriod);
        $overage = max(0, $usedUnits - $included);

        return new SegmentCharge(
            includedUnits: $included,
            overageUnits: $overage,
            basePaise: $this->divideRounded($plan['base_price_paise'] * $days, $daysInPeriod),
            overagePaise: $this->divideRounded($overage * $plan['overage_rate_micros'], self::MICROS_PER_PAISA),
        );
    }

    private function divideRounded(int $value, int $divisor): int
    {
        return intdiv(2 * $value + $divisor, 2 * $divisor);
    }
}
