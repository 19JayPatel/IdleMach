<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\Machine;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isActive() && ($user->isBuyer() || $user->isAdmin() || $user->isOwner());
    }

    public function view(User $user, Booking $booking): bool
    {
        if (! $user->isActive()) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($user->isBuyer()) {
            return (int) $booking->buyer_id === (int) $user->getKey();
        }

        if ($user->isOwner()) {
            $companyId = $user->company()->value('id');

            return $companyId !== null
                && $booking->relationLoaded('machine')
                    ? (int) $booking->machine->company_id === (int) $companyId
                    : $booking->machine()->where('company_id', $companyId)->exists();
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->isActive() && $user->isBuyer();
    }
}
