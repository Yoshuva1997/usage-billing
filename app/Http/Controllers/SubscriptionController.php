<?php

namespace App\Http\Controllers;

use App\Billing\SubscriptionManager;
use App\Models\Customer;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SubscriptionController extends Controller
{
    public function __construct(private SubscriptionManager $subscriptions) {}

    public function store(Request $request, int $customer): JsonResponse
    {
        $customer = $this->merchant()->customers()->findOrFail($customer);
        abort_if($customer->subscription()->exists(), 409, 'The customer already has a subscription.');

        $this->subscriptions->subscribe($customer, $this->plan($request), today()->toImmutable());

        return $this->show($customer, 201);
    }

    public function update(Request $request, int $customer): JsonResponse
    {
        $customer = $this->merchant()->customers()->findOrFail($customer);
        $subscription = $customer->subscription()->firstOrFail();

        $this->subscriptions->changePlan($subscription, $this->plan($request), today()->toImmutable());

        return $this->show($customer);
    }

    private function plan(Request $request): Plan
    {
        $data = $request->validate(['plan_id' => ['required', 'integer']]);

        return $this->merchant()->plans()->findOrFail($data['plan_id']);
    }

    private function show(Customer $customer, int $status = 200): JsonResponse
    {
        $subscription = Subscription::where('customer_id', $customer->id)->with('periods.plan', 'cycles')->sole();

        return response()->json(['data' => $subscription], $status);
    }
}
