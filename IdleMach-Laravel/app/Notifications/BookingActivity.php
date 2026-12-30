<?php

namespace App\Notifications;

use App\Models\Booking;
use Illuminate\Notifications\Notification;

class BookingActivity extends Notification
{
    public function __construct(private readonly Booking $booking, private readonly string $message) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{booking_id: int, message: string} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'booking_id' => $this->booking->id,
            'message' => $this->booking->booking_number.': '.$this->message,
        ];
    }
}
