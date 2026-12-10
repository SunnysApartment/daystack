<?php

namespace App\Actions;

use App\Models\User;

class MakeUsername
{
    /** Local part lower-cased, odd characters become `_`, 3..30 long, `_2`, `_3`… until unique. */
    public static function fromEmail(string $email): string
    {
        $base = preg_replace('/[^a-z0-9_]/', '_', strtolower(strstr($email, '@', true) ?: $email));
        $base = str_pad(substr($base, 0, 30), 3, '_');

        $name = $base;
        for ($n = 2; User::where('username', $name)->exists(); $n++) {
            $suffix = "_$n";
            $name = substr($base, 0, 30 - strlen($suffix)).$suffix;
        }

        return $name;
    }
}
