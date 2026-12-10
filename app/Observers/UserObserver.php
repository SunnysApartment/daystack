<?php

namespace App\Observers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;

/** Rows owned by a user vanish through DB cascades, which fire no model events, so other rows' counters are recounted. */
class UserObserver
{
    /** Kept static because the container builds a fresh observer for each event. @var array<int, array<string, list<int>>> */
    private static array $affected = [];

    public function deleting(User $user): void
    {
        self::$affected[$user->id] = [
            'posts' => Comment::where('author_id', $user->id)->pluck('post_id')->unique()->all(),
        ];
    }

    public function deleted(User $user): void
    {
        $a = self::$affected[$user->id] ?? null;
        unset(self::$affected[$user->id]);
        if (! $a) {
            return;
        }
        // One UPDATE with a subquery, so the recount is atomic.
        Post::whereKey($a['posts'])->update(['comment_count' => Comment::selectRaw('count(*)')->whereColumn('post_id', 'posts.id')]);
    }
}
