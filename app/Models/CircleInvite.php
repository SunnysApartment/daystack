<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** A link that lets one person in, once. Only a hash of it is kept. */
class CircleInvite extends Model
{
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }

    /** @return string the token for the link; it cannot be read back later */
    public static function issue(Circle $circle, User $inviter): string
    {
        $token = Str::random(40);
        (new self)->forceFill([
            'circle_id' => $circle->id, 'inviter_id' => $inviter->id,
            'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays(14),
        ])->save();

        return $token;
    }

    /** Unused, in date, and its sender is still in the circle. */
    public function scopeForToken(Builder $q, string $token): void
    {
        $q->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())
            ->whereExists(fn ($m) => $m->selectRaw('1')->from('circle_user')->join('users', 'users.id', '=', 'circle_user.user_id')
                ->whereColumn('circle_user.circle_id', 'circle_invites.circle_id')
                ->whereColumn('circle_user.user_id', 'circle_invites.inviter_id')->whereNull('users.blocked_at'));
    }

    /** False when the circle is full. Someone already in keeps the invite unused. */
    public function accept(User $user): bool
    {
        return DB::transaction(function () use ($user) {
            $circle = Circle::lockForUpdate()->findOrFail($this->circle_id); // two people joining at once queue up here
            $members = DB::table('circle_user')->where('circle_id', $circle->id);
            if ((clone $members)->where('user_id', $user->id)->exists()) {
                return true;
            }
            if ((clone $members)->count() >= Circle::MAX_MEMBERS || ! self::whereKey($this->id)->delete()) {
                return false;
            }
            $circle->members()->attach($user->id, ['joined_on' => now($user->timezone)->toDateString()]);

            return true;
        });
    }
}
