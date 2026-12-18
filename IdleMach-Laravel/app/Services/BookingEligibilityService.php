<?php

namespace App\Services;

use App\Models\Machine;
use App\Models\User;

class BookingEligibilityService
{
    /**
     * @return array{ok:bool,error:?string}
     */
    public function check(User $buyer, Machine $machine): array
    {
        if (! $buyer->isBuyer() || ! $buyer->isActive()) {
            return ['ok' => false, 'error' => 'Only active buyer accounts can submit booking requests.'];
        }

        if ($machine->approval_status !== Machine::APPROVAL_APPROVED) {
            return ['ok' => false, 'error' => 'This machine is not approved for booking.'];
        }

        if ($machine->operational_status !== Machine::OPERATION_ACTIVE) {
            return ['ok' => false, 'error' => 'This machine is not currently active for booking.'];
        }

        $machine->loadMissing('company.user');
        $owner = $machine->company?->user;
        if (! $owner instanceof User) {
            return ['ok' => false, 'error' => 'This machine cannot be booked because owner information is unavailable.'];
        }

        // Conservative: blocked/inactive owner account cannot receive new booking requests.
        if (! $owner->isActive()) {
            return ['ok' => false, 'error' => 'This machine is not available for booking at this time.'];
        }

        if ((int) $owner->getKey() === (int) $buyer->getKey()) {
            return ['ok' => false, 'error' => 'You cannot request a booking for your own machine.'];
        }

        if ((float) $machine->hourly_rate <= 0) {
            return ['ok' => false, 'error' => 'This machine does not have valid pricing configured.'];
        }

        return ['ok' => true, 'error' => null];
    }
}
