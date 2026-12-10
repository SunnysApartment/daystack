<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Enums\Visibility;
use App\Observers\PostObserver;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

// slug, excerpt, reading_minutes, comment_count and author_id are not fillable.
#[Fillable(['visibility', 'status', 'title', 'mood', 'music', 'body_md', 'published_at'])]
#[ObservedBy(PostObserver::class)]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    protected $attributes = ['body_md' => ''];

    protected static function booted(): void
    {
        static::saving(function (Post $post) {
            // A random suffix keeps entry links unguessable.
            if (! $post->slug) {
                $post->slug = (Str::limit(Str::slug((string) $post->title), 80, '') ?: 'entry').'-'.Str::lower(Str::random(10));
            }
            if ($post->status === PostStatus::Published && ! $post->published_at) {
                $post->published_at = now();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'author_id' => 'integer', // ids compare with === to auth()->id(); some drivers return them as strings
            'visibility' => Visibility::class,
            'status' => PostStatus::class,
            'published_at' => 'datetime',
            'edited_at' => 'datetime',
        ];
    }

    /** The title, or for an untitled entry its date in the writer's time zone. */
    public function displayTitle(): string
    {
        if (filled($this->title)) {
            return $this->title;
        }

        return ($this->published_at ?? $this->created_at ?? now())->copy()
            ->timezone($this->author?->timezone ?? config('app.timezone'))->format('l, F j, Y');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PostRevision::class);
    }

    /** Published and its time has come. */
    public function scopeLive(Builder $q): void
    {
        $q->where('status', PostStatus::Published->value)->where('published_at', '<=', now());
    }

    /** What strangers' lists may show: live Public entries of unblocked writers. */
    public function scopeListable(Builder $q): void
    {
        $q->live()->where('visibility', Visibility::Public->value)
            ->whereHas('author', fn (Builder $a) => $a->whereNull('blocked_at'));
    }

    /** What an admin may moderate: live Public entries of any writer (blocked ones included). */
    public function scopeModeratable(Builder $q): void
    {
        $q->live()->where('visibility', Visibility::Public->value);
    }

    /**
     * What the viewer may open by direct link: their own entries, live Public ones, and live Friends ones whose writer
     * added the viewer. Never a blocked writer's. Admins get no extra reach.
     */
    public function scopeOpenableBy(Builder $q, ?User $viewer): void
    {
        $viewer = $viewer?->blocked_at ? null : $viewer; // a blocked account is a stranger

        $q->whereHas('author', fn (Builder $a) => $a->whereNull('blocked_at'))
            ->where(function (Builder $q) use ($viewer) {
                $q->where(fn (Builder $q) => $q->live()->where('visibility', Visibility::Public->value));
                if ($viewer) {
                    $q->orWhere('posts.author_id', $viewer->id)
                        ->orWhere(fn (Builder $q) => $q->live()->where('visibility', Visibility::Friends->value)
                            ->whereExists(fn ($f) => $f->selectRaw('1')->from('follows')
                                ->whereColumn('follows.follower_id', 'posts.author_id')
                                ->where('follows.following_id', $viewer->id)));
                }
            });
    }

    /** A missing post and a hidden post both throw the same ModelNotFoundException. */
    public static function findByLink(string $username, string $slug, ?User $viewer): self
    {
        return static::query()
            ->openableBy($viewer)
            ->where('slug', $slug)
            ->whereHas('author', fn (Builder $a) => $a->where('username', strtolower($username)))
            ->firstOrFail();
    }
}
