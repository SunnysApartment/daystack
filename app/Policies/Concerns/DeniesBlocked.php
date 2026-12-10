<?php

namespace App\Policies\Concerns;

use App\Models\User;

trait DeniesBlocked
{
    /** A blocked account can do nothing, whatever the ability. */
    public function before(?User $user): ?bool
    {
        return $user?->blocked_at ? false : null;
    }
}
