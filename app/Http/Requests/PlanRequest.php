<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PlanRequest extends FormRequest
{
    public function rules(): array
    {
        $required = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [
                $required, 'string', 'max:255',
                Rule::unique('plans')
                    ->where('merchant_id', $this->attributes->get('merchant')->id)
                    ->ignore($this->route('plan')),
            ],
            // Fixed after creation: open cycles were sized from it.
            'billing_cycle' => $this->isMethod('post')
                ? ['required', Rule::in(['monthly', 'yearly'])]
                : ['prohibited'],
            'base_price_paise' => [$required, 'integer', 'min:0', 'max:100000000000'],
            'included_units' => [$required, 'integer', 'min:0', 'max:10000000000'],
            'overage_rate_micros' => [$required, 'integer', 'min:0', 'max:100000000'],
        ];
    }
}
