<?php

namespace Tests\Feature;

use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    private Merchant $merchant;

    private Plan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->merchant = $this->merchant();
        $this->plan = Plan::factory()->create(['merchant_id' => $this->merchant->id]);
    }

    private function dashboard(): array
    {
        $this->artisan('usage:aggregate', ['--from' => '2026-01-01']);

        return $this->withToken('test-key')
            ->getJson("/merchants/{$this->merchant->id}/dashboard")
            ->assertOk()
            ->json('data');
    }

    /** @param array<string, int> $usage */
    private function customerWithUsage(array $usage, string $startedOn = '2026-05-01'): Subscription
    {
        $subscription = $this->subscribe($this->plan, $startedOn);
        foreach ($usage as $date => $units) {
            $this->usage($subscription, $date, $units);
        }

        return $subscription;
    }

    public function test_top_customers_are_the_five_highest_this_month(): void
    {
        $this->travelTo('2026-06-10');
        foreach ([10, 60, 30, 50, 20, 40] as $units) {
            $this->customerWithUsage(['2026-06-02' => $units], '2026-06-01');
        }

        $top = $this->dashboard()['top_customers'];

        $this->assertSame([60, 50, 40, 30, 20], array_column($top, 'units_this_month'));
        $this->assertEquals(2.0, $top[0]['allowance_used_percent']);
    }

    public function test_projected_overage_extends_the_daily_average_to_the_cycle_end(): void
    {
        $this->travelTo('2026-06-11 09:00');
        // 2000 units in 10 finished days projects to 6000, which is 3000 over at Rs 0.50.
        $this->customerWithUsage(['2026-06-01' => 1_200, '2026-06-10' => 800, '2026-06-11' => 10], '2026-06-01');

        $data = $this->dashboard();

        $this->assertSame(150_000, $data['projected_overage_revenue_paise']);
        $this->assertSame(['used_units' => 2_010, 'included_units' => 3_000], $data['current_cycle_usage']);
    }

    public function test_projection_uses_the_new_price_after_a_plan_edit(): void
    {
        $this->travelTo('2026-06-30');
        $this->customerWithUsage(['2026-06-30' => 3_100], '2026-06-01');
        $this->assertSame(5_000, $this->dashboard()['projected_overage_revenue_paise']);

        $this->withToken('test-key')
            ->patchJson("/plans/{$this->plan->id}", ['overage_rate_micros' => 1_000_000])
            ->assertOk();

        $this->assertSame(10_000, $this->dashboard()['projected_overage_revenue_paise']);
    }

    public function test_churn_risk_compares_the_same_days_of_both_months(): void
    {
        $this->travelTo('2026-06-11');
        $risk = $this->customerWithUsage(['2026-05-05' => 100, '2026-06-05' => 49]);
        $this->customerWithUsage(['2026-05-05' => 100, '2026-06-05' => 50]);  // exactly 50% is not flagged
        $this->customerWithUsage(['2026-05-05' => 100, '2026-05-25' => 900, '2026-06-05' => 90]); // later days ignored
        $this->customerWithUsage(['2026-06-05' => 10]);                       // no earlier usage

        $churn = $this->dashboard()['churn_risk'];

        $this->assertSame([$risk->customer_id], array_column($churn, 'customer_id'));
        $this->assertEquals(51.0, $churn[0]['drop_percent']);
    }

    public function test_churn_risk_on_the_first_compares_the_last_two_full_months(): void
    {
        $this->travelTo('2026-07-01');
        $this->customerWithUsage(['2026-05-31' => 100, '2026-06-30' => 20]);

        $this->assertCount(1, $this->dashboard()['churn_risk']);
    }

    public function test_an_empty_merchant_and_a_foreign_merchant(): void
    {
        $data = $this->dashboard();
        $this->assertSame([], $data['top_customers']);
        $this->assertSame(0, $data['projected_overage_revenue_paise']);

        $other = $this->merchant('other-key');
        $this->withToken('test-key')->getJson("/merchants/{$other->id}/dashboard")->assertNotFound();
    }
}
