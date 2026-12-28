<?php

namespace App\Notifications;

use App\Models\Machine;
use Illuminate\Notifications\Notification;

class MachineApprovalActivity extends Notification
{
    public function __construct(private readonly Machine $machine, private readonly string $message) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{machine_id: int, message: string} */
    public function toDatabase(object $notifiable): array
    {
        return [
            'machine_id' => $this->machine->id,
            'message' => $this->machine->name.': '.$this->message,
        ];
    }
}
