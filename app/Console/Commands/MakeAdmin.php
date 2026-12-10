<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** The only way to change is_admin: no web form or route does. */
#[Signature('daystack:make-admin {username : The account username} {--revoke : Remove admin instead of granting it}')]
class MakeAdmin extends Command
{
    protected $description = 'Make an account an admin, or take admin away with --revoke';

    public function handle(): int
    {
        $username = strtolower((string) $this->argument('username'));
        $user = User::where('username', $username)->first();

        if (! $user) {
            $this->error("No account with the username \"{$username}\".");

            return self::FAILURE;
        }

        $user->forceFill(['is_admin' => ! $this->option('revoke')])->save(); // not fillable on purpose
        $this->info($user->is_admin ? "{$user->username} is now an admin." : "{$user->username} is no longer an admin.");

        return self::SUCCESS;
    }
}
