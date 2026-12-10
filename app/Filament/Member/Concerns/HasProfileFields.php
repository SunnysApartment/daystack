<?php

namespace App\Filament\Member\Concerns;

use App\Models\User;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\TextInput;

trait HasProfileFields
{
    /** Usernames are stored lower-case, so `Ada` clashes with `ada`. */
    protected function usernameField(?User $ignore = null): TextInput
    {
        return TextInput::make('username')
            ->required()
            ->minLength(3)
            ->maxLength(30)
            ->regex('/^[A-Za-z0-9_]+$/')
            ->validationMessages(['regex' => 'Use letters, numbers or underscores only.'])
            ->dehydrateStateUsing(fn ($state) => strtolower((string) $state))
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) use ($ignore) {
                if (User::where('username', strtolower((string) $value))->when($ignore, fn ($q) => $q->whereKeyNot($ignore->id))->exists()) {
                    $fail('That username is taken.');
                }
            });
    }

    public static function validTimezone(?string $tz): bool
    {
        return is_string($tz) && in_array($tz, timezone_identifiers_list(), true);
    }

    protected function timezoneHidden(): Hidden
    {
        return Hidden::make('timezone')->default('UTC');
    }
}
