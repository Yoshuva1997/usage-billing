<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreUsageRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        $oldest = today()->subDays(config('billing.late_usage_days'))->toDateString();

        return [
            'idempotency_key' => ['required', 'string', 'max:64'],
            'customer_id' => ['required', 'integer'],
            'units' => ['required', 'integer', 'min:1', 'max:1000000'],
            'usage_date' => ['sometimes', 'date_format:Y-m-d', "after_or_equal:{$oldest}", 'before_or_equal:today'],
        ];
    }

    public function messages(): array
    {
        return ['idempotency_key.required' => 'The Idempotency-Key header is required.'];
    }
}
