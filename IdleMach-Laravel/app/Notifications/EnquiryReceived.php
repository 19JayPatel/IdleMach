<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

class EnquiryReceived extends Notification
{
    public function __construct(private readonly int $idEnquiry) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['enquiry_id' => $this->idEnquiry, 'message' => 'New contact enquiry #'.$this->idEnquiry];
    }
}
