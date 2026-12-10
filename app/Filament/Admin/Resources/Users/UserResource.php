<?php

namespace App\Filament\Admin\Resources\Users;

use App\Filament\Admin\Resources\Users\Pages\ListUsers;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Accounts, with Block and Unblock. No edit form, and nothing here can change is_admin. */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $slug = 'users';

    protected static ?string $modelLabel = 'user';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static bool $isGloballySearchable = false;

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('username')->searchable()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('created_at')->label('Joined')->date()->sortable(),
                IconColumn::make('is_admin')->label('Admin')->boolean(),
                TextColumn::make('blocked_at')->label('Blocked')->badge()->color('danger')->since()->placeholder('-'),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                // Never yourself and never another admin: an admin is demoted from the console first.
                Action::make('block')->label('Block')->icon('heroicon-o-no-symbol')->color('danger')->requiresConfirmation()
                    ->visible(fn (User $record) => static::canBeBlocked($record) && $record->blocked_at === null)
                    ->action(function (User $record) {
                        $record->forceFill(['blocked_at' => now(), 'remember_token' => Str::random(60)])->save();
                        // The next request is refused anyway (EnsureNotBlocked, canAccessPanel); this also drops the stored sessions.
                        if (config('session.driver') === 'database') {
                            DB::table(config('session.table', 'sessions'))->where('user_id', $record->id)->delete();
                        }
                    }),
                Action::make('unblock')->label('Unblock')->icon('heroicon-o-check-circle')->requiresConfirmation()
                    ->visible(fn (User $record) => static::canBeBlocked($record) && $record->blocked_at !== null)
                    ->action(fn (User $record) => $record->forceFill(['blocked_at' => null])->save()),
            ]);
    }

    private static function canBeBlocked(User $record): bool
    {
        return ! $record->is_admin && $record->id !== auth()->id();
    }

    public static function getPages(): array
    {
        return ['index' => ListUsers::route('/')];
    }
}
