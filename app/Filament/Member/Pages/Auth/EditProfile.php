<?php

namespace App\Filament\Member\Pages\Auth;

use App\Enums\Visibility;
use App\Filament\Member\Concerns\HasProfileFields;
use Filament\Auth\Pages\EditProfile as BaseEditProfile;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class EditProfile extends BaseEditProfile
{
    use HasProfileFields;

    public function form(Schema $schema): Schema
    {
        $user = $this->getUser();
        $zones = array_combine(timezone_identifiers_list(), timezone_identifiers_list());

        return $schema->components([
            $this->getNameFormComponent()->label('Display name'),
            $this->usernameField($user),
            Textarea::make('bio')->maxLength(500)->rows(3),
            FileUpload::make('avatar_path')
                ->label('Avatar')
                ->image()
                ->acceptedFileTypes(['image/png', 'image/jpeg', 'image/gif', 'image/webp'])
                ->maxSize(5120)
                ->disk(config('filesystems.default'))
                ->directory('avatars/'.$user->id)
                ->visibility('private')
                ->preventFilePathTampering(),
            Repeater::make('links')
                ->schema([
                    TextInput::make('label')->required()->maxLength(60),
                    TextInput::make('url')->url()->required()->maxLength(255),
                ])
                ->columns(2)
                ->maxItems(5)
                ->addActionLabel('Add link')
                ->default([]),
            Select::make('default_visibility')->options(Visibility::class)->required()->native(false),
            Select::make('timezone')->options($zones)->searchable()->required()->in(array_keys($zones)),
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            $this->getCurrentPasswordFormComponent(),
        ]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['links'] = array_values($data['links'] ?? []);
        $data['bio'] ??= '';

        return $data;
    }
}
