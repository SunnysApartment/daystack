<?php

namespace App\Models;

use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// user_id and done_at are set only by the TaskList component.
#[Fillable(['body'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['done_at' => 'datetime', 'user_id' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The owner's list: open tasks (oldest first), then tasks done since the owner's local midnight. */
    public function scopeShowingFor(Builder $query, User $owner): void
    {
        $midnight = now()->setTimezone($owner->timezone ?: config('app.timezone'))->startOfDay()->utc();

        $query->where('user_id', $owner->id)
            ->where(fn (Builder $q) => $q->whereNull('done_at')->orWhere('done_at', '>=', $midnight))
            ->orderByRaw('done_at is not null') // portable: false sorts before true
            ->orderBy('created_at')->orderBy('id');
    }
}
