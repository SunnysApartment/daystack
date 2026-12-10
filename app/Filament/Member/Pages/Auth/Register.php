<?php

namespace App\Filament\Member\Pages\Auth;

use App\Filament\Member\Concerns\HasProfileFields;
use Filament\Auth\Http\Responses\Contracts\RegistrationResponse;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Http;

class Register extends BaseRegister
{
    use HasProfileFields;

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getNameFormComponent(),
            $this->usernameField(),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->timezoneHidden(),
            $this->turnstileField(),
        ]);
    }

    /** Spam check. Fails closed: no answer from Cloudflare means no account. */
    protected function turnstileField(): ViewField
    {
        return ViewField::make('captcha')
            ->view('filament.member.turnstile')
            ->hiddenLabel()
            ->hidden(fn () => blank(config('services.turnstile.secret_key')))
            ->dehydrated(false)
            ->required()
            ->validationMessages(['required' => 'Please wait for the check above to finish, then try again.'])
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                $passed = rescue(fn () => Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                    'secret' => config('services.turnstile.secret_key'),
                    'response' => (string) $value,
                    'remoteip' => request()->ip(),
                ])->json('success') === true, false, false);

                if (! $passed) {
                    $fail('The check did not go through. Please try it again.');
                }
            });
    }

    public function register(): ?RegistrationResponse
    {
        try {
            return parent::register();
        } finally {
            $this->dispatch('turnstile-reset'); // tokens work once, so a failed try needs a fresh one
        }
    }

    protected function mutateFormDataBeforeRegister(array $data): array
    {
        // The browser supplies the zone; anything that is not a real identifier becomes UTC.
        $data['timezone'] = static::validTimezone($data['timezone'] ?? null) ? $data['timezone'] : 'UTC';

        return $data;
    }
}
