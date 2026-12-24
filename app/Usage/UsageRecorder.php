<?php

namespace App\Usage;

use App\Models\Customer;
use App\Models\Subscription;
use App\Models\UsageEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class UsageRecorder
{
    /** Returns the stored event. wasRecentlyCreated is false when the request was a retry. */
    public function record(Customer $customer, string $key, int $units, ?string $date): UsageEvent
    {
        $usageDate = $date ?? today()->toDateString();

        $event = DB::transaction(function () use ($customer, $key, $units, $usageDate) {
            // Shared, so writes run in parallel but wait while this customer is being invoiced.
            $subscription = Subscription::where('customer_id', $customer->id)->sharedLock()->first();
            $identity = ['customer_id' => $customer->id, 'idempotency_key' => $key];

            if ($reason = $this->closedReason($subscription, $usageDate)) {
                // A retry of an event we already hold is still a success.
                return UsageEvent::where($identity)->first()
                    ?? throw ValidationException::withMessages(['usage_date' => $reason]);
            }

            // The unique index decides who wins, so there is no check-then-insert race.
            return UsageEvent::createOrFirst($identity, ['usage_date' => $usageDate, 'units' => $units]);
        }, attempts: 3);

        if ($event->units !== $units || ($date && ! str_starts_with($event->usage_date, $date))) {
            throw new ConflictHttpException('This idempotency key was already used for a different event.');
        }

        return $event;
    }

    private function closedReason(?Subscription $subscription, string $date): ?string
    {
        return match (true) {
            $subscription === null => 'The customer has no subscription.',
            $date < $subscription->started_on->toDateString() => 'The date is before the subscription started.',
            $subscription->billed_through && $date <= $subscription->billed_through->toDateString() => 'The date is in a cycle that is already invoiced.',
            default => null,
        };
    }
}
