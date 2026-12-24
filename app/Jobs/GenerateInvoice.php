<?php

namespace App\Jobs;

use App\Billing\InvoiceGenerator;
use App\Models\BillingCycle;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class GenerateInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $billingCycleId) {}

    public function handle(InvoiceGenerator $generator): void
    {
        $generator->generate(BillingCycle::findOrFail($this->billingCycleId));
    }
}
