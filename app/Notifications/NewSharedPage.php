<?php

namespace App\Notifications;

use App\Models\CirclePage;
use App\Models\User;

class NewSharedPage extends ActivityNotification
{
    public function __construct(User $actor, public CirclePage $page)
    {
        parent::__construct($actor);
    }

    protected function title(): string
    {
        return $this->actor->name.' wrote a page in '.$this->page->circle->name;
    }

    protected function ids(): array
    {
        return ['circle_id' => $this->page->circle_id];
    }

    protected function url(): string
    {
        return route('shared.show', ['circle' => $this->page->circle_id, 'day' => $this->page->day], false);
    }
}
