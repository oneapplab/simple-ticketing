<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TicketNotification extends Notification
{
    public function __construct(
        public readonly string $title,
        public readonly string $body,
        public readonly array $contact = [],
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $subject = str_replace(["\r", "\n"], ' ', $this->title);
        $message = (new MailMessage())->subject(config('app.name') . ': ' . $subject)->line($this->body);

        foreach (['name', 'email', 'phone'] as $field) {
            if (!empty($this->contact[$field])) {
                $label = __("simple-ticketing::tickets.fields.{$field}");
                $message->line($label . ': ' . $this->contact[$field]);
            }
        }

        return $message;
    }
}
