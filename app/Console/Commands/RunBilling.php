<?php

namespace App\Console\Commands;

use App\Jobs\GenerateInvoice;
use App\Models\BillingCycle;
use Illuminate\Console\Command;

class RunBilling extends Command
{
    protected $signature = 'billing:run';

    protected $description = 'Queue an invoice job for every billing cycle that has ended';

    public function handle(): int
    {
        $jobs = 0;

        BillingCycle::due()->select('id')->chunkById(500, function ($cycles) use (&$jobs) {
            foreach ($cycles as $cycle) {
                GenerateInvoice::dispatch($cycle->id);
                $jobs++;
            }
        });

        $this->info("Queued {$jobs} invoice job(s).");

        return self::SUCCESS;
    }
}
