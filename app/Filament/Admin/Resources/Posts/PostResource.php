<?php

namespace App\Filament\Admin\Resources\Posts;

use App\Filament\Admin\Resources\Posts\Pages\ListPosts;
use App\Filament\Admin\Resources\Posts\Pages\ViewPost;
use App\Models\Post;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Live Public entries of any writer, read-only, with Delete. Private, Friends, draft and scheduled entries do not exist here (404). */
class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    protected static ?string $slug = 'posts';

    protected static ?string $modelLabel = 'post';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static bool $isGloballySearchable = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->moderatable()->with('author');
    }

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->is_admin;
    }

    public static function canView($record): bool
    {
        return static::canViewAny();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return (bool) auth()->user()?->can('remove', $record);
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()->authorize(fn (Post $record) => static::canDelete($record));
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->state(fn (Post $record) => $record->displayTitle())->limit(60)->searchable()->sortable(),
                TextColumn::make('author.username')->label('Author'),
                TextColumn::make('published_at')->dateTime()->sortable(),
                TextColumn::make('comment_count')->label('Comments'),
            ])
            ->defaultSort('published_at', 'desc')
            ->recordUrl(fn (Post $record) => static::getUrl('view', ['record' => $record]))
            ->recordActions([static::deleteAction()]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            TextEntry::make('title')->state(fn (Post $record) => $record->displayTitle()),
            TextEntry::make('author.username')->label('Author'),
            TextEntry::make('published_at')->dateTime(),
            ViewEntry::make('body_md')->label('Body')->view('filament.admin.post-body'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'view' => ViewPost::route('/{record}'),
        ];
    }
}
