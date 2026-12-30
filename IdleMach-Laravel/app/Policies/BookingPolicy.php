<?php

namespace App\Policies;

use App\Models\Booking;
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

    public function accept(User $user, Booking $booking): bool
    {
        return $this->ownerOwnsBooking($user, $booking);
    }

    public function reject(User $user, Booking $booking): bool
    {
        return $this->ownerOwnsBooking($user, $booking);
    }

    public function startWork(User $user, Booking $booking): bool
    {
        return $this->ownerOwnsBooking($user, $booking);
    }

    public function finishWork(User $user, Booking $booking): bool
    {
        return $this->ownerOwnsBooking($user, $booking);
    }

    public function confirmCompletion(User $user, Booking $booking): bool
    {
        return $user->isActive() && $user->isBuyer() && (int) $booking->buyer_id === (int) $user->getKey();
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->isActive() && $user->isBuyer() && (int) $booking->buyer_id === (int) $user->getKey();
    }

    public function review(User $user, Booking $booking): bool
    {
        return $user->isActive() && $user->isBuyer() && (int) $booking->buyer_id === (int) $user->getKey();
    }

    public function downloadDocument(User $user, Booking $booking): bool
    {
        return $user->isActive() && (($user->isBuyer() && (int) $booking->buyer_id === (int) $user->getKey())
            || $this->ownerOwnsBooking($user, $booking));
    }

    private function ownerOwnsBooking(User $user, Booking $booking): bool
    {
        if (! $user->isActive() || ! $user->isOwner()) {
            return false;
        }

        $companyId = $user->company()->value('id');
        if ($companyId === null) {
            return false;
        }

        if ($booking->relationLoaded('machine')) {
            return (int) $booking->machine->company_id === (int) $companyId;
        }

        return $booking->machine()->where('company_id', $companyId)->exists();
    }
}
