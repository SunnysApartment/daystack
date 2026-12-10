<?php

namespace App\Notifications;

use App\Models\Circle;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CircleInvitation extends Notification
{
    public function __construct(public User $from, public Circle $circle, public string $url) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("{$this->from->name} wants to keep a journal with you")
            ->greeting('Hello,')
            ->line("{$this->from->name} invited you to \"{$this->circle->name}\", a shared journal on Daystack. Each of you writes a few lines about your day, and you read each other's.")
            ->action('See the invitation', $this->url)
            ->line('The link works once and lasts 14 days. If you do not know this person, ignore this email. You will not get another one.');
    }
}
