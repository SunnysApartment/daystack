<?php

namespace App\Models;

use App\Support\Outbox;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A question and, once it is told, its story. */
#[Fillable(['question'])]
class Story extends Model
{
    protected function casts(): array
    {
        return ['storybook_id' => 'integer', 'asked_at' => 'datetime', 'emailed_at' => 'datetime', 'answered_at' => 'datetime'];
    }

    public function storybook(): BelongsTo
    {
        return $this->belongsTo(Storybook::class);
    }

    /** Whoever holds this link may read and write this one answer, nothing else. */
    public function link(): string
    {
        return Outbox::link('story.answer', $this);
    }
}
