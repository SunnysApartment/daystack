<?php

namespace App\Observers;

use App\Models\Comment;
use App\Models\Post;
use App\Notifications\NewComment;
use App\Notifications\NewReply;

class CommentObserver
{
    public function created(Comment $comment): void
    {
        Post::whereKey($comment->post_id)->increment('comment_count');

        $parent = $comment->parent;
        $target = $parent ? $parent->author : $comment->post->author;
        // Only people who can read the entry right now hear about it (a removed friend no longer can).
        if ($target && $target->id !== $comment->author_id && Post::whereKey($comment->post_id)->openableBy($target)->exists()) {
            $target->notify($parent ? new NewReply($comment->author, $comment) : new NewComment($comment->author, $comment));
        }
    }

    public function deleted(Comment $comment): void
    {
        // Replies cascade in the DB without events, so recount instead of decrementing.
        Post::whereKey($comment->post_id)->update(['comment_count' => Comment::selectRaw('count(*)')->whereColumn('post_id', 'posts.id')]);
    }
}
