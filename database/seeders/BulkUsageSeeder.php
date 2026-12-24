<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Load data for checking query plans. Multiplies the demo events until usage_events holds
 * at least 50 lakh rows. MySQL/MariaDB only.
 */
class BulkUsageSeeder extends Seeder
{
    public function run(): void
    {
        $target = 5_000_000;
        $count = DB::table('usage_events')->count();

        for ($round = 1; $count > 0 && $count < $target; $round++) {
            $count += DB::affectingStatement(
                "insert into usage_events (customer_id, idempotency_key, usage_date, units)
                 select customer_id, concat('bulk-{$round}-', id), usage_date, units from usage_events"
            );
            $this->command->info(number_format($count).' rows');
        }
    }
}
