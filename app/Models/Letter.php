<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Sealed until its day, for everyone, its writer included. `opens_on` stays a plain Y-m-d string. */
#[Fillable(['recipient_name', 'recipient_email', 'title', 'body_md', 'opens_on'])]
class Letter extends Model
{
    protected function casts(): array
    {
        return ['author_id' => 'integer', 'delivered_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** Asked whenever the letter is shown; the nightly job only sends word of it. The day is the writer's. */
    public function isOpen(): bool
    {
        return $this->opens_on <= now($this->author->timezone)->toDateString();
    }

    public function toSelf(): bool
    {
        return $this->recipient_email === null;
    }
}
