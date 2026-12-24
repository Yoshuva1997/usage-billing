<?php

namespace App\Billing;

final readonly class SegmentCharge
{
    public function __construct(
        public int $includedUnits,
        public int $overageUnits,
        public int $basePaise,
        public int $overagePaise,
    ) {}
}
