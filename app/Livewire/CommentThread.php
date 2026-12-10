<?php

namespace App\Livewire;

use App\Models\Comment;
use App\Models\Post;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

class CommentThread extends Component
{
    /** Replies nest this deep at most, so a hostile thread cannot recurse without end. */
    public const MAX_DEPTH = 6;

    #[Locked]
    public int $postId;

    public string $body = '';

    /** Id of the comment being answered; checked against the post on every submit. */
    public ?int $replyTo = null;

    public function mount(int $postId): void
    {
        $this->postId = $postId;
        $this->post();
    }

    /** Never trust the prop: every call loads the post again for the current viewer. */
    private function post(): Post
    {
        return Post::query()->openableBy(auth()->user())->find($this->postId) ?? abort(403);
    }

    public function startReply(int $id): void
    {
        $this->replyTo = $id;
        $this->resetErrorBag();
    }

    public function cancelReply(): void
    {
        $this->replyTo = null;
        $this->resetErrorBag();
    }

    public function submit(): void
    {
        $post = $this->post();
        Gate::authorize('comment', $post);
        $user = auth()->user();

        $parent = null;
        if ($this->replyTo !== null) {
            $parent = Comment::visibleTo($user)->where('post_id', $post->id)->whereNull('removed_at')->find($this->replyTo) ?? abort(403);
            $depth = 1;
            for ($up = $parent; $up?->parent_id; $depth++) {
                $up = Comment::find($up->parent_id);
            }
            if ($depth >= self::MAX_DEPTH) { // same limit as the Reply button
                $this->addError('body', 'This conversation is nested too deeply to reply to.');

                return;
            }
        }

        $this->body = trim($this->body);
        $this->validate(['body' => ['required', 'string', 'min:2', 'max:10000']]);

        $comment = new Comment(['post_id' => $post->id, 'parent_id' => $parent?->id, 'body_md' => $this->body]);
        $comment->author_id = $user->id;
        $comment->save();

        $this->reset('body', 'replyTo');
        $this->dispatch('sound', name: 'comment');
    }

    public function remove(int $id): void
    {
        $post = $this->post();
        $comment = Comment::visibleTo(auth()->user())->where('post_id', $post->id)->find($id) ?? abort(403);
        Gate::authorize('remove', $comment);

        // Kept in the thread as "comment removed"; the text stays in the database for moderators.
        $comment->removed_at ??= now();
        $comment->save();
        $this->dispatch('sound', name: 'click');
    }

    public function render()
    {
        $user = auth()->user();
        $post = $this->post();

        $all = Comment::visibleTo($user)->where('post_id', $post->id)->with('author')->oldest()->oldest('id')->get();

        return view('livewire.comment-thread', [
            'post' => $post,
            'byParent' => $all->groupBy(fn (Comment $c) => $c->parent_id ?? 0),
            'canComment' => (bool) $user?->can('comment', $post),
            // Buttons are only a hint; remove() re-checks the policy.
            // Same rule as CommentPolicy::remove: an admin only on a live Public entry, even when also a friend.
            'moderates' => $user && ($user->id === $post->author_id || ($user->is_admin && Post::moderatable()->whereKey($post->id)->exists())),
        ]);
    }
}
