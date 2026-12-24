<?php

namespace Tests\Unit;

use App\Billing\BillingCalculator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BillingCalculatorTest extends TestCase
{
    #[DataProvider('cases')]
    public function test_it_charges_a_segment(
        array $plan, int $days, int $daysInPeriod, int $used,
        int $included, int $overage, int $basePaise, int $overagePaise,
    ): void {
        [$price, $allowance, $rate] = $plan;

        $charge = (new BillingCalculator)->charge([
            'base_price_paise' => $price,
            'included_units' => $allowance,
            'overage_rate_micros' => $rate,
        ], $days, $daysInPeriod, $used);

        $this->assertSame(
            [$included, $overage, $basePaise, $overagePaise],
            [$charge->includedUnits, $charge->overageUnits, $charge->basePaise, $charge->overagePaise],
        );
    }

    public static function cases(): array
    {
        $plan = [300_000, 3_000, 500_000]; // Rs 3000, 3000 units, Rs 0.50 per extra unit

        return [
            'full cycle, no usage' => [$plan, 30, 30, 0, 3_000, 0, 300_000, 0],
            'usage exactly at the allowance' => [$plan, 30, 30, 3_000, 3_000, 0, 300_000, 0],
            'one unit over' => [$plan, 30, 30, 3_001, 3_000, 1, 300_000, 50],
            'half a cycle halves price and allowance' => [$plan, 15, 30, 2_000, 1_500, 500, 150_000, 25_000],
            'single day' => [$plan, 1, 30, 100, 100, 0, 10_000, 0],
            'base price rounds to the nearest paisa' => [[100, 0, 0], 20, 30, 0, 0, 0, 67, 0],
            'half a paisa rounds up' => [[1, 0, 0], 15, 30, 0, 0, 0, 1, 0],
            'part unit of allowance goes to the customer' => [[0, 100, 10_000], 10, 31, 33, 33, 0, 0, 0],
            'rate below one paisa' => [[0, 0, 1_500], 30, 30, 1_000, 0, 1_000, 0, 150],
            'no included units' => [[0, 0, 500_000], 30, 30, 10, 0, 10, 0, 500],
            'free plan' => [[0, 100, 0], 30, 30, 500, 100, 400, 0, 0],
        ];
    }
}
