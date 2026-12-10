<?php

namespace App\Notifications;

use App\Models\Story;
use App\Support\Outbox;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\HtmlString;

class StoryQuestion extends Notification
{
    public function __construct(public Story $story) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $book = $this->story->storybook;
        $from = $book->owner->name;
        $first = ! $book->stories()->whereNotNull('answered_at')->exists();
        $stop = Outbox::link('story.stop', $book);

        return (new MailMessage)->subject($first ? "{$from} would love to hear your stories" : "This week's question from {$from}")
            ->greeting("Hello {$book->teller_name},")
            ->lineIf($first, "{$from} is collecting your stories to keep in the family, one question a week. If you answer this one, we'll send you another next week.")
            ->line($this->story->question)
            ->action('Write your answer', $this->story->link())
            ->line("You don't need an account. A few lines are plenty, and you can come back to this link to add more.")
            ->line(new HtmlString('<a href="'.e($stop).'">Stop these emails</a>'));
    }
}
