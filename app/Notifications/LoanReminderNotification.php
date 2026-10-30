<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class LoanReminderNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $identifier,
        public string $title,
        public string $message,
        public string $url,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return 'loan_reminder';
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'loan_reminder',
            'identifier' => $this->identifier,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
        ];
    }
}
