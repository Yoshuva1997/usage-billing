<?php

namespace Tests\Feature;

use App\Billing\InvoiceGenerator;
use App\Jobs\GenerateInvoice;
use App\Models\BillingCycle;
use App\Models\Invoice;
use App\Models\Merchant;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use LogicException;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private function invoice(Subscription $subscription, string $cycleStart): Invoice
    {
        $cycle = $subscription->cycles()->where('starts_on', $cycleStart)->sole();

        return app(InvoiceGenerator::class)->generate($cycle);
    }

    public function test_full_cycle_with_overage(): void
    {
        $subscription = $this->subscribe(Plan::factory()->create(), '2026-06-01');
        $this->usage($subscription, '2026-06-01', 2_000);
        $this->usage($subscription, '2026-06-30', 1_500);
        $this->usage($subscription, '2026-07-01', 9_999); // next cycle

        $this->travelTo('2026-07-01 00:15');
        $invoice = $this->invoice($subscription, '2026-06-01');

        $this->assertSame([300_000, 25_000, 325_000], [$invoice->base_paise, $invoice->overage_paise, $invoice->total_paise]);
    }

    public function test_mid_cycle_start_prorates_price_and_allowance(): void
    {
        $subscription = $this->subscribe(Plan::factory()->create(), '2026-06-16');
        $this->usage($subscription, '2026-06-20', 1_600);

        $this->travelTo('2026-07-01');
        $invoice = $this->invoice($subscription, '2026-06-16');

        // 15 of 30 days: 1500 units included, 100 over.
        $this->assertSame([150_000, 5_000], [$invoice->base_paise, $invoice->overage_paise]);
    }

    public function test_start_on_the_last_day_of_february_in_a_leap_year(): void
    {
        $subscription = $this->subscribe(Plan::factory()->create(['base_price_paise' => 290_000]), '2028-02-29');

        $this->travelTo('2028-03-01');

        $this->assertSame(10_000, $this->invoice($subscription, '2028-02-29')->base_paise);
    }

    public function test_plan_change_bills_each_part_on_its_own_terms(): void
    {
        $basic = Plan::factory()->create();
        $pro = Plan::factory()->create([
            'merchant_id' => $basic->merchant_id,
            'base_price_paise' => 600_000, 'included_units' => 9_000, 'overage_rate_micros' => 200_000,
        ]);
        $subscription = $this->subscribe($basic, '2026-06-01');
        $this->changePlan($subscription, $pro, '2026-06-11');
        $this->usage($subscription, '2026-06-10', 1_100); // last day on basic: 1000 included
        $this->usage($subscription, '2026-06-11', 6_500); // first day on pro: 6000 included

        $this->travelTo('2026-07-01');
        $invoice = $this->invoice($subscription, '2026-06-01');

        $this->assertSame([10, 20], $invoice->lines->pluck('days')->all());
        $this->assertSame([100_000, 400_000], $invoice->lines->pluck('base_paise')->all());
        $this->assertSame([5_000, 10_000], $invoice->lines->pluck('overage_paise')->all());
        $this->assertSame(515_000, $invoice->total_paise);
    }

    public function test_two_changes_on_one_day_keep_only_the_last(): void
    {
        [$a, $b, $c] = Plan::factory()->count(3)->create(['merchant_id' => Merchant::factory()->create()->id]);
        $subscription = $this->subscribe($a, '2026-06-01');
        $this->changePlan($subscription, $b, '2026-06-11');
        $this->changePlan($subscription, $c, '2026-06-11');

        $this->assertSame([$a->id, $c->id], $subscription->periods()->orderBy('starts_on')->pluck('plan_id')->all());
    }

    public function test_switching_from_monthly_to_yearly_ends_the_cycle_early(): void
    {
        $monthly = Plan::factory()->create();
        $yearly = Plan::factory()->create([
            'merchant_id' => $monthly->merchant_id, 'billing_cycle' => 'yearly', 'base_price_paise' => 3_650_000,
        ]);
        $subscription = $this->subscribe($monthly, '2026-06-01');
        $this->changePlan($subscription, $yearly, '2026-06-11');

        $this->travelTo('2026-06-11 12:00');
        $this->assertSame(100_000, $this->invoice($subscription, '2026-06-01')->base_paise);

        // 11 June to 31 December is 204 days.
        $this->travelTo('2027-01-01');
        $this->assertSame(2_040_000, $this->invoice($subscription, '2026-06-11')->base_paise);
        $this->assertTrue($subscription->cycles()->where('starts_on', '2027-01-01')->where('ends_on', '2027-12-31')->exists());
    }

    public function test_plan_change_before_the_billing_run_does_not_touch_the_finished_cycle(): void
    {
        $basic = Plan::factory()->create();
        $pro = Plan::factory()->create(['merchant_id' => $basic->merchant_id, 'base_price_paise' => 600_000]);
        $subscription = $this->subscribe($basic, '2026-06-01');

        $this->travelTo('2026-07-01 00:05');
        $this->changePlan($subscription, $pro, '2026-07-01');

        $this->assertSame(300_000, $this->invoice($subscription, '2026-06-01')->total_paise);
        $this->travelTo('2026-08-01');
        $this->assertSame(600_000, $this->invoice($subscription, '2026-07-01')->total_paise);
    }

    public function test_running_twice_creates_one_invoice(): void
    {
        $subscription = $this->subscribe(Plan::factory()->create(), '2026-06-01');
        $this->travelTo('2026-07-01');

        $first = $this->invoice($subscription, '2026-06-01');
        $second = $this->invoice($subscription, '2026-06-01');

        $this->assertTrue($first->is($second));
        $this->assertSame(1, Invoice::count());
        $this->assertSame(2, BillingCycle::count());
    }

    public function test_an_unfinished_cycle_cannot_be_invoiced(): void
    {
        $subscription = $this->subscribe(Plan::factory()->create(), '2026-06-01');
        $this->travelTo('2026-06-30 23:59');

        $this->expectException(LogicException::class);
        $this->invoice($subscription, '2026-06-01');
    }

    public function test_later_price_edits_do_not_change_an_issued_invoice(): void
    {
        $plan = Plan::factory()->create();
        $subscription = $this->subscribe($plan, '2026-06-01');
        $this->travelTo('2026-07-01');
        $invoice = $this->invoice($subscription, '2026-06-01');

        $plan->update(['base_price_paise' => 1]);

        $this->assertEquals(300_000, $invoice->fresh()->total_paise);
        $this->assertEquals(300_000, $invoice->lines()->sole()->base_price_paise);
    }

    public function test_billing_run_queues_only_finished_uninvoiced_cycles(): void
    {
        $plan = Plan::factory()->create();
        $due = $this->subscribe($plan, '2026-06-01');
        $done = $this->subscribe($plan, '2026-06-01');
        $this->subscribe($plan, '2026-07-01');
        $this->travelTo('2026-07-01');
        $this->invoice($done, '2026-06-01');

        Queue::fake();
        $this->artisan('billing:run')->assertSuccessful();

        Queue::assertPushed(GenerateInvoice::class, 1);
        Queue::assertPushed(fn (GenerateInvoice $job) => $job->billingCycleId === $due->cycles()->sole()->id);
    }
}
