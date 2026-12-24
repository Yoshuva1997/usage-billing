<?php

namespace App\Billing;

use Carbon\CarbonImmutable;

final readonly class CycleSegment
{
    public function __construct(
        public int $cycleId,
        public int $customerId,
        public int $planId,
        public CarbonImmutable $cycleStart,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public int $units,
        public int $unitsToday,
    ) {}

    public function days(): int
    {
        return (int) $this->from->diffInDays($this->to) + 1;
    }

    /** Usage expected by the end of the segment if the daily average so far holds. */
    public function projectedUnits(CarbonImmutable $today): int
    {
        if ($this->to->lt($today)) {
            return $this->units;
        }

        $daysLeft = (int) $today->diffInDays($this->to) + 1;
        $fullDays = (int) $this->from->diffInDays($today);

        // Today is incomplete, so it only counts towards the average when there is nothing else.
        if ($fullDays === 0) {
            return $this->units * $daysLeft;
        }

        $before = $this->units - $this->unitsToday;

        return max($this->units, $before + (int) round($before / $fullDays * $daysLeft));
    }
}
