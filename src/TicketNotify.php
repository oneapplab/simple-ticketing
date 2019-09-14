<?php

namespace Yeknava\SimpleTicketing;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class TicketNotify extends Notification
{
    use Queueable;

    protected $data;

    public function __construct(array $data)
    {
        $this->data = $data;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        $subject = config('app.name');
        if(!empty($data['title'])) {
            $subject .= ': '.$data['title'];
        }

        $msg = (new MailMessage)
                    ->subject($subject)
                    ->line($data['body']);

        if(isset($data['email'])) {
            $msg = $msg->action('email', 'mailto:'.$data['email']);
        }
        if(isset($data['phone'])) {
            $msg = $msg->action('phone', 'tel:'.$data['phone']);
        }

        return $msg;
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function toArray($notifiable)
    {
        return [
            //
        ];
    }
}
