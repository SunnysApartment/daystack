<?php

namespace App\Models;

use App\Notifications\StoryQuestion;
use App\Support\Outbox;
use App\Support\StoryQuestions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One person's stories, collected by a family member a question a week. `next_on` stays a plain Y-m-d string. */
#[Fillable(['teller_name', 'teller_email'])]
class Storybook extends Model
{
    /** Questions left waiting before we stop asking. */
    public const PATIENCE = 3;

    protected function casts(): array
    {
        return ['owner_id' => 'integer', 'paused_at' => 'datetime'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function stories(): HasMany
    {
        return $this->hasMany(Story::class);
    }

    /** The next question goes out only once the first is answered, and stops when a few are left waiting. */
    public function isDue(): bool
    {
        return ! $this->paused_at && $this->next_on <= now($this->owner->timezone)->toDateString()
            && $this->waiting() < ($this->stories()->whereNotNull('answered_at')->exists() ? self::PATIENCE : 1);
    }

    public function waiting(): int
    {
        return $this->stories()->whereNotNull('asked_at')->whereNull('answered_at')->count();
    }

    /** The owner's own questions first, then the list. Null when there is nothing left to ask. */
    public function askNext(): ?Story
    {
        $story = $this->stories()->whereNull('asked_at')->oldest('id')->first();
        if (! $story) {
            $next = collect(StoryQuestions::LIST)->diff($this->stories()->pluck('question'))->first();
            if (! $next) {
                return null;
            }
            $story = $this->stories()->make(['question' => $next]);
        }
        $story->forceFill(['asked_at' => now()])->save();
        $this->forceFill(['next_on' => now($this->owner->timezone)->addWeek()->toDateString()])->save();

        $story->setRelation('storybook', $this);
        if ($this->teller_email && Outbox::send($this->teller_email, new StoryQuestion($story))) {
            $story->forceFill(['emailed_at' => now()])->save();
        }

        return $story;
    }
}
