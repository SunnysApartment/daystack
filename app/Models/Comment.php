<?php

namespace App\Models;

use App\Observers\CommentObserver;
use Database\Factories\CommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

// removed_at and author_id are not fillable.
#[Fillable(['post_id', 'parent_id', 'body_md'])]
#[ObservedBy(CommentObserver::class)]
class Comment extends Model
{
    /** @use HasFactory<CommentFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::saving(function (Comment $comment) {
            if ($comment->parent_id && (int) static::whereKey($comment->parent_id)->value('post_id') !== (int) $comment->post_id) {
                throw ValidationException::withMessages(['parent_id' => 'A reply must belong to the same post as its parent.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['removed_at' => 'datetime', 'post_id' => 'integer', 'author_id' => 'integer', 'parent_id' => 'integer'];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'parent_id');
    }

    /** For a single post's thread: visible when the post is openable and the author is not blocked. */
    public function scopeVisibleTo(Builder $q, ?User $viewer): void
    {
        $q->whereHas('post', fn (Builder $p) => $p->openableBy($viewer))
            ->whereHas('author', fn (Builder $a) => $a->whereNull('blocked_at'));
    }

    /** For cross-post listings: only comments on listable posts by unblocked authors. */
    public function scopeListable(Builder $q): void
    {
        $q->whereHas('post', fn (Builder $p) => $p->listable())
            ->whereHas('author', fn (Builder $a) => $a->whereNull('blocked_at'));
    }
}
