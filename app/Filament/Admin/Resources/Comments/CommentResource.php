<?php

namespace App\Filament\Admin\Resources\Comments;

use App\Filament\Admin\Resources\Comments\Pages\ListComments;
use App\Models\Comment;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Comments on moderatable posts only. Remove is the soft removal members use, so threads stay intact. */
class CommentResource extends Resource
{
    protected static ?string $model = Comment::class;

    protected static ?string $slug = 'comments';

    protected static ?string $modelLabel = 'comment';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static bool $isGloballySearchable = false;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereHas('post', fn (Builder $p) => $p->moderatable())->with(['author', 'post']);
    }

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
                TextColumn::make('body_md')->label('Comment')->limit(120)->wrap()
                    ->formatStateUsing(fn (string $state, Comment $record) => $record->removed_at ? '[removed]' : $state),
                TextColumn::make('author.username')->label('By'),
                TextColumn::make('post.title')->label('On')->state(fn (Comment $record) => $record->post->displayTitle())->limit(40),
                TextColumn::make('created_at')->label('Written')->since()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('remove')->label('Remove')->icon('heroicon-o-trash')->color('danger')->requiresConfirmation()
                    ->authorize('remove')
                    ->visible(fn (Comment $record) => $record->removed_at === null)
                    ->action(function (Comment $record) {
                        $record->removed_at = now();
                        $record->save();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListComments::route('/')];
    }
}
