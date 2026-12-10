<?php

namespace App\Filament\Member\Pages\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;

class RequestPasswordReset extends BaseRequestPasswordReset
{
    /** Emails are stored lowercase, so "Ada@Example.com" must find "ada@example.com". */
    protected function getCredentialsFromFormData(array $data): array
    {
        return ['email' => mb_strtolower(trim($data['email']))];
    }
}
