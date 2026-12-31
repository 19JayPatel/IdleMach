<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Notifications\BookingActivity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireBookings extends Command
{
    protected $signature = 'bookings:expire';

    protected $description = 'Release unanswered pending requests after 24 hours';

    public function handle(): int
    {
        Booking::where('status', Booking::STATUS_PENDING)->where('created_at', '<=', now()->subDay())
            ->select('id')->eachById(function (Booking $candidate) {
                DB::transaction(function () use ($candidate) {
                    $booking = Booking::lockForUpdate()->find($candidate->id);
                    if (! $booking?->isOverdue()) {
                        return;
                    }

                    $booking->forceFill(['status' => Booking::STATUS_EXPIRED, 'expired_at' => now()])->save();
                    foreach ([$booking->buyer, $booking->machine->company->user] as $user) {
                        $user?->notify(new BookingActivity($booking, 'Request expired after 24 hours without a response.'));
                    }
                }, 3);
            });

        return self::SUCCESS;
    }
}
