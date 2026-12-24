<?php

namespace Tests\Feature;

use App\Billing\InvoiceGenerator;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class UsageTest extends TestCase
{
    use RefreshDatabase;

    private Subscription $subscription;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 10:00');
        $plan = Plan::factory()->create(['merchant_id' => $this->merchant()->id]);
        $this->subscription = $this->subscribe($plan, '2026-06-19');
    }

    private function send(array $data = [], string $key = 'evt-1', string $apiKey = 'test-key'): TestResponse
    {
        return $this->postJson('/usage', $data + ['customer_id' => $this->subscription->customer_id, 'units' => 5], [
            'Authorization' => "Bearer {$apiKey}",
            'Idempotency-Key' => $key,
        ]);
    }

    public function test_it_records_an_event(): void
    {
        $this->send()->assertCreated()->assertJsonPath('data.usage_date', '2026-06-20');
    }

    public function test_a_retry_is_not_counted_twice(): void
    {
        $id = $this->send()->assertCreated()->json('data.id');

        $this->travelTo('2026-06-21 00:01');
        $this->send()->assertOk()->assertJsonPath('data.id', $id);

        $this->assertSame(1, UsageEvent::count());
    }

    public function test_reusing_a_key_for_a_different_event_is_a_conflict(): void
    {
        $this->send();

        $this->send(['units' => 6])->assertConflict();
        $this->send(['usage_date' => '2026-06-19'])->assertConflict();
    }

    public function test_invalid_requests_are_rejected(): void
    {
        $this->send(['units' => 0])->assertUnprocessable();
        $this->send(['usage_date' => '2026-06-21'])->assertUnprocessable();
        $this->send(['usage_date' => '2026-06-16'])->assertUnprocessable();
        $this->send(['usage_date' => '2026-06-18'])->assertUnprocessable(); // before the subscription
        $this->send(key: '')->assertUnprocessable();
        $this->send(apiKey: 'wrong')->assertUnauthorized();

        $this->assertSame(0, UsageEvent::count());
    }

    public function test_a_merchant_cannot_record_usage_for_another_merchants_customer(): void
    {
        $this->send(['customer_id' => Customer::factory()->create()->id])->assertNotFound();
    }

    public function test_an_invoiced_day_is_closed_but_retries_still_succeed(): void
    {
        $this->travelTo('2026-06-30');
        $this->send()->assertCreated();

        $this->travelTo('2026-07-01');
        app(InvoiceGenerator::class)->generate($this->subscription->cycles()->firstOrFail());

        $this->send(['usage_date' => '2026-06-30'])->assertOk();
        $this->send(['usage_date' => '2026-06-30'], 'evt-2')->assertUnprocessable();
    }

    public function test_the_rate_limit_is_per_merchant(): void
    {
        config(['billing.usage_rate_limit' => 2]);
        $this->merchant('other-key');

        $this->send(key: 'a')->assertCreated();
        $this->send(key: 'b')->assertCreated();
        $this->send(key: 'c')->assertTooManyRequests();
        $this->send(apiKey: 'other-key')->assertNotFound();
    }

    public function test_aggregation_replaces_totals_and_picks_up_late_events(): void
    {
        $this->usage($this->subscription, '2026-06-19', 10);
        $this->usage($this->subscription, '2026-06-20', 1);
        $this->usage($this->subscription, '2026-06-20', 2);

        $this->artisan('usage:aggregate');
        $this->artisan('usage:aggregate');
        $this->assertSame(['2026-06-19' => 10, '2026-06-20' => 3], $this->totals());

        $this->usage($this->subscription, '2026-06-19', 5);
        $this->artisan('usage:aggregate');
        $this->assertSame(['2026-06-19' => 15, '2026-06-20' => 3], $this->totals());
    }

    public function test_aggregation_covers_every_customer_across_chunks(): void
    {
        config(['billing.aggregation_chunk' => 2]);
        $plan = $this->subscription->currentPeriod()->plan;

        foreach (range(1, 4) as $i) {
            $this->usage($this->subscribe($plan, '2026-06-20'), '2026-06-20', $i);
        }

        $this->artisan('usage:aggregate')->expectsOutput('Queued 3 aggregation job(s).');

        $this->assertEquals(10, DB::table('daily_usage')->sum('units'));
    }

    private function totals(): array
    {
        return DB::table('daily_usage')->orderBy('usage_date')->pluck('units', 'usage_date')
            ->map(fn ($units) => (int) $units)->all();
    }
}
