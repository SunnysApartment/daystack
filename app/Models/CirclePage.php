<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// circle_id, author_id and day are set only by the SharedDay component. `day` stays a plain Y-m-d string.
#[Fillable(['body_md'])]
class CirclePage extends Model
{
    protected function casts(): array
    {
        return ['circle_id' => 'integer', 'author_id' => 'integer'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }

    /**
     * The one reading rule: the viewer is in the circle, the day is not before they joined, and it is their own page or
     * they have written theirs for that day. Never a blocked writer's. Admins get no extra reach.
     */
    public function scopeReadableBy(Builder $q, ?User $viewer): void
    {
        $id = $viewer && ! $viewer->blocked_at ? $viewer->id : 0;

        $q->whereHas('author', fn (Builder $a) => $a->whereNull('blocked_at'))
            ->whereExists(fn ($m) => $m->selectRaw('1')->from('circle_user')
                ->whereColumn('circle_user.circle_id', 'circle_pages.circle_id')
                ->whereColumn('circle_user.joined_on', '<=', 'circle_pages.day')
                ->where('circle_user.user_id', $id))
            ->where(fn (Builder $q) => $q->where('circle_pages.author_id', $id)
                ->orWhereExists(fn ($p) => $p->selectRaw('1')->from('circle_pages as mine')
                    ->whereColumn('mine.circle_id', 'circle_pages.circle_id')
                    ->whereColumn('mine.day', 'circle_pages.day')
                    ->where('mine.author_id', $id)));
    }
}
