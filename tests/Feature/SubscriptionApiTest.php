<?php

namespace Tests\Feature;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_plans_subscribe_and_change_plan(): void
    {
        $this->travelTo('2026-06-10');
        $this->merchant();
        $this->withToken('test-key');

        $terms = ['billing_cycle' => 'monthly', 'base_price_paise' => 100, 'included_units' => 1, 'overage_rate_micros' => 1];
        $basic = $this->postJson('/plans', ['name' => 'Basic'] + $terms)->assertCreated()->json('data.id');
        $pro = $this->postJson('/plans', ['name' => 'Pro'] + $terms)->assertCreated()->json('data.id');
        $this->getJson('/plans')->assertJsonCount(2, 'data');

        $customer = $this->postJson('/customers', ['name' => 'Beta', 'email' => 'beta@example.com'])->assertCreated()->json('data.id');
        $url = "/customers/{$customer}/subscription";

        $this->postJson($url, ['plan_id' => $basic])->assertCreated();
        $this->postJson($url, ['plan_id' => $basic])->assertConflict();
        $this->patchJson($url, ['plan_id' => $basic])->assertUnprocessable();
        $this->patchJson($url, ['plan_id' => Plan::factory()->create()->id])->assertNotFound();

        $this->travelTo('2026-06-20');
        $this->patchJson($url, ['plan_id' => $pro])->assertOk()
            ->assertJsonPath('data.periods.0.ends_on', '2026-06-19')
            ->assertJsonPath('data.periods.1.starts_on', '2026-06-20');

        $this->getJson("/customers/{$customer}/invoices")->assertOk()->assertJsonCount(0, 'data');
    }
}
