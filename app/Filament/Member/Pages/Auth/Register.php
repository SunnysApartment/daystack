<?php

namespace App\Filament\Member\Pages\Auth;

use App\Filament\Member\Concerns\HasProfileFields;
use Filament\Auth\Pages\Register as BaseRegister;
use Filament\Schemas\Schema;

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
        ]);
    }

    protected function mutateFormDataBeforeRegister(array $data): array
    {
        // The browser supplies the zone; anything that is not a real identifier becomes UTC.
        $data['timezone'] = static::validTimezone($data['timezone'] ?? null) ? $data['timezone'] : 'UTC';

        return $data;
    }
}
