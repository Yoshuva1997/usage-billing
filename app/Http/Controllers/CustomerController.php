<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                Rule::unique('customers')->where('merchant_id', $this->merchant()->id),
            ],
        ]);

        return response()->json(['data' => $this->merchant()->customers()->create($data)], 201);
    }

    public function invoices(int $customer): JsonResponse
    {
        $customer = $this->merchant()->customers()->findOrFail($customer);

        return response()->json(
            Invoice::whereHas('cycle.subscription', fn ($query) => $query->where('customer_id', $customer->id))
                ->with('cycle', 'lines')
                ->latest('id')
                ->paginate(20)
        );
    }
}
