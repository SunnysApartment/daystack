<?php

namespace App\Notifications;

use App\Models\Letter;

/** Tells the writer, inside Daystack, that a letter's day has come. */
class LetterOpened extends ActivityNotification
{
    public function __construct(public Letter $letter)
    {
        parent::__construct($letter->author);
    }

    protected function title(): string
    {
        return 'A letter you sealed on '.$this->letter->created_at->format('F j, Y').' is open';
    }

    protected function ids(): array
    {
        return ['letter_id' => $this->letter->id];
    }

    protected function url(): string
    {
        return route('letters.show', $this->letter, false);
    }
}
