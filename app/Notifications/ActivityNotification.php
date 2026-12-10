<?php

namespace App\Notifications;

use App\Models\Post;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/** Database-only notification; subclasses give the title and the ids to link to. */
abstract class ActivityNotification extends Notification
{
    public function __construct(public User $actor) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    abstract protected function title(): string;

    /** Relative URL of the "View" button; the page itself decides who may open it. */
    abstract protected function url(): string;

    /** @return array<string, int|null> */
    protected function ids(): array
    {
        return [];
    }

    protected function postUrl(Post $post, string $fragment = ''): string
    {
        return route('post.show', [$post->author->username, $post->slug], false).$fragment;
    }

    /**
     * Filament's database message (title and a View button) plus actor_id and the target ids for de-duplication.
     * Safe rule: the title holds only the actor's name, never post or comment text, and the link is the normal page URL,
     * which answers 404 once the recipient can no longer open the post.
     */
    public function toArray(object $notifiable): array
    {
        return FilamentNotification::make()->title($this->title())
            ->actions([Action::make('view')->label('View')->url($this->url())->markAsRead()])
            ->getDatabaseMessage() + ['actor_id' => $this->actor->id] + $this->ids();
    }
}
