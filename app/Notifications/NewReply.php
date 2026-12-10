<?php

namespace App\Notifications;

use App\Models\Comment;
use App\Models\User;

class NewReply extends ActivityNotification
{
    public function __construct(User $actor, public Comment $comment)
    {
        parent::__construct($actor);
    }

    protected function title(): string
    {
        return $this->actor->name.' replied to your comment';
    }

    protected function ids(): array
    {
        return ['post_id' => $this->comment->post_id, 'comment_id' => $this->comment->id];
    }

    protected function url(): string
    {
        return $this->postUrl($this->comment->post, '#comment-'.$this->comment->id);
    }
}
