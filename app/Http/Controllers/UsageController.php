<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUsageRequest;
use App\Usage\UsageRecorder;
use Illuminate\Http\JsonResponse;

class UsageController extends Controller
{
    public function store(StoreUsageRequest $request, UsageRecorder $recorder): JsonResponse
    {
        $customer = $this->merchant()->customers()->findOrFail($request->integer('customer_id'));

        $event = $recorder->record(
            $customer,
            $request->validated('idempotency_key'),
            $request->integer('units'),
            $request->validated('usage_date'),
        );

        return response()->json(['data' => [
            'id' => $event->id,
            'customer_id' => $event->customer_id,
            'usage_date' => $event->usage_date,
            'units' => $event->units,
        ]], $event->wasRecentlyCreated ? 201 : 200);
    }
}
