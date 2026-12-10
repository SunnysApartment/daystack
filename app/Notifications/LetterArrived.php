<?php

namespace App\Notifications;

use App\Models\Letter;
use App\Support\Outbox;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the person the letter is for. It never carries the title or the words, only the link. */
class LetterArrived extends Notification
{
    public function __construct(public Letter $letter) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $from = $this->letter->toSelf() ? 'You' : $this->letter->author->name;

        return (new MailMessage)->subject($this->letter->toSelf() ? 'You wrote yourself a letter' : $from.' wrote you a letter')
            ->greeting('Hello '.($this->letter->recipient_name ?? $this->letter->author->name).',')
            ->line($from.' wrote this on '.$this->letter->created_at->format('F j, Y').' and sealed it until today.')
            ->action('Open your letter', Outbox::link('letter.open', $this->letter))
            ->line('The link is private, so keep this email if you want to read the letter again.');
    }
}
