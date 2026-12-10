<?php

namespace App\Policies;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Policies\Concerns\DeniesBlocked;

class CommentPolicy
{
    use DeniesBlocked;

    /** Comment author or post author on a post they can open; an admin on any live Public entry. */
    public function remove(User $user, Comment $comment): bool
    {
        $post = $comment->post;

        if ($user->is_admin && Post::moderatable()->whereKey($post->getKey())->exists()) {
            return true;
        }

        if (! app(PostPolicy::class)->view($user, $post)) {
            return false;
        }

        return $user->id === $comment->author_id
            || $user->id === $post->author_id;
    }
}
