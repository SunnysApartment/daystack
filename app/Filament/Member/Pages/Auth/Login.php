<?php

namespace App\Filament\Member\Pages\Auth;

use Filament\Auth\Pages\Login as BaseLogin;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;

class Login extends BaseLogin
{
    /** Emails are stored lowercase, so "Ada@Example.com" must find "ada@example.com". */
    protected function getCredentialsFromFormData(#[\SensitiveParameter] array $data): array
    {
        return ['email' => mb_strtolower(trim($data['email'])), 'password' => $data['password']];
    }

    /** Runs only after the password checked out, so naming the reason leaks nothing. */
    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        if ($user->blocked_at ?? null) {
            throw ValidationException::withMessages(['data.email' => 'This account has been blocked.']);
        }

        return parent::isUserAllowedToAccessPanel($user);
    }
}
