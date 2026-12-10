<?php

namespace App\Notifications;

class NewFriend extends ActivityNotification
{
    protected function title(): string
    {
        return $this->actor->name.' added you as a friend';
    }

    protected function url(): string
    {
        return route('profile', $this->actor->username, false);
    }
}
