<?php

namespace App\Http\Controllers;

use App\Billing\PlanCatalog;
use App\Http\Requests\PlanRequest;
use Illuminate\Http\JsonResponse;

class PlanController extends Controller
{
    public function index(PlanCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => array_values($catalog->forMerchant($this->merchant()->id))]);
    }

    public function store(PlanRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->merchant()->plans()->create($request->validated())], 201);
    }

    public function update(PlanRequest $request, int $plan): JsonResponse
    {
        $plan = $this->merchant()->plans()->findOrFail($plan);
        $plan->update($request->validated());

        return response()->json(['data' => $plan]);
    }
}
