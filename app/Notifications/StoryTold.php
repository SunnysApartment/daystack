<?php

namespace App\Notifications;

use App\Models\Story;

class StoryTold extends ActivityNotification
{
    public function __construct(public Story $story)
    {
        parent::__construct($story->storybook->owner);
    }

    protected function title(): string
    {
        return $this->story->storybook->teller_name.' told you a story';
    }

    protected function ids(): array
    {
        return ['story_id' => $this->story->id];
    }

    protected function url(): string
    {
        return route('stories.show', $this->story->storybook_id, false);
    }
}
