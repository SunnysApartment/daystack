<?php

namespace App\Observers;

use App\Models\Follow;
use App\Notifications\NewFriend;

class FollowObserver
{
    /** Adding a friend tells them; removing one sends nothing. */
    public function created(Follow $follow): void
    {
        $follow->following->notify(new NewFriend($follow->follower));
    }
}
