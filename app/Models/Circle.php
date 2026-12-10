<?php

namespace App\Models;

use App\Enums\PostStatus;
use App\Enums\Visibility;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** A shared journal: a few people, each writing their own page for the same day. */
#[Fillable(['name'])]
class Circle extends Model
{
    public const MAX_MEMBERS = 12;

    /** In the order they joined; a blocked member is nowhere to be seen. */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('id', 'joined_on')->withTimestamps()
            ->whereNull('users.blocked_at')->orderBy('circle_user.id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(CirclePage::class);
    }

    public function invites(): HasMany
    {
        return $this->hasMany(CircleInvite::class);
    }

    public function scopeJoinedBy(Builder $q, ?User $user): void
    {
        $q->whereExists(fn ($m) => $m->selectRaw('1')->from('circle_user')
            ->whereColumn('circle_user.circle_id', 'circles.id')->where('circle_user.user_id', $user?->id ?? 0));
    }

    /** The longest-standing member looks after the circle: they may remove people and end it. */
    public function keeper(): ?User
    {
        return $this->members->first();
    }

    /** The member's pages go home to their own journal as Private entries, so leaving never costs anyone their words. */
    public function leave(User $user): void
    {
        DB::transaction(function () use ($user) {
            foreach ($this->pages()->where('author_id', $user->id)->orderBy('day')->get() as $page) {
                $noon = Carbon::parse($page->day.' 12:00', $user->timezone)->utc();
                $post = (new Post)->forceFill(['author_id' => $user->id]);
                $post->fill([
                    'title' => $this->name, 'body_md' => $page->body_md,
                    'visibility' => Visibility::Private, 'status' => PostStatus::Published,
                    'published_at' => $noon->min(now()), // today's noon may still be ahead
                ])->save();
                $page->delete();
            }
            DB::table('circle_user')->where('circle_id', $this->id)->where('user_id', $user->id)->delete();
            if (! DB::table('circle_user')->where('circle_id', $this->id)->exists()) {
                $this->delete();
            }
        });
        $this->unsetRelation('members');
    }

    /** Ends the circle for everyone, blocked members included. */
    public function end(): void
    {
        DB::transaction(function () {
            User::whereIn('id', DB::table('circle_user')->where('circle_id', $this->id)->pluck('user_id'))->get()
                ->each(fn (User $u) => $this->leave($u));
        });
    }
}
