<?php

namespace App\Policies;

use App\Models\Post;
use App\Models\User;
use App\Policies\Concerns\DeniesBlocked;

class PostPolicy
{
    use DeniesBlocked;

    public function view(?User $user, Post $post): bool
    {
        return Post::query()->whereKey($post->getKey())->openableBy($user)->exists();
    }

    public function create(User $user): bool
    {
        return ! config('daystack.require_verified_email') || (bool) $user->email_verified_at; // blocked users are refused by before()
    }

    public function update(User $user, Post $post): bool
    {
        return $user->id === $post->author_id;
    }

    public function delete(User $user, Post $post): bool
    {
        return $user->id === $post->author_id;
    }

    /** Moderation: an admin may remove a live Public entry, whoever wrote it (never Private, Friends, draft or scheduled). */
    public function remove(User $user, Post $post): bool
    {
        return $user->is_admin && Post::moderatable()->whereKey($post->getKey())->exists();
    }

    public function comment(?User $user, Post $post): bool
    {
        return $this->interact($user, $post);
    }

    private function interact(?User $user, Post $post): bool
    {
        if (! $user || (config('daystack.require_verified_email') && ! $user->email_verified_at)) {
            return false;
        }

        return $this->view($user, $post);
    }
}
