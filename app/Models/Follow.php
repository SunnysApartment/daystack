<?php

namespace App\Models;

use App\Observers\FollowObserver;
use Database\Factories\FollowFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Validation\ValidationException;

#[Fillable(['follower_id', 'following_id'])]
#[ObservedBy(FollowObserver::class)]
class Follow extends Pivot
{
    /** @use HasFactory<FollowFactory> */
    use HasFactory;

    protected $table = 'follows';

    public $incrementing = false;

    public $timestamps = true;

    protected static function booted(): void
    {
        static::saving(function (Follow $follow) {
            if ($follow->follower_id == $follow->following_id) {
                throw ValidationException::withMessages(['following_id' => 'You cannot add yourself as a friend.']);
            }
        });
    }

    protected function casts(): array
    {
        return ['follower_id' => 'integer', 'following_id' => 'integer'];
    }

    public function follower(): BelongsTo
    {
        return $this->belongsTo(User::class, 'follower_id');
    }

    public function following(): BelongsTo
    {
        return $this->belongsTo(User::class, 'following_id');
    }
}
