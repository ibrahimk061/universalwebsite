<?php

namespace App\Filament\Resources\BlogPosts\Tables;

use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Models\BlogPost;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class BlogPostsTable
{
    public static function configure(Table $table): Table
    {
        $tz = (string) config('store.display_timezone', 'Asia/Dhaka');

        return $table
            ->defaultSort('published_at', 'desc')
            ->columns([
                TextColumn::make('title')->searchable()->sortable()->limit(70)
                    ->description(fn (BlogPost $record) => $record->url()),
                TextColumn::make('status')->badge()
                    ->state(fn (BlogPost $record) => match (true) {
                        $record->isVisible() => 'Published',
                        $record->status === PageStatus::Published => 'Scheduled',
                        default => 'Draft',
                    })
                    ->color(fn (string $state) => match ($state) {
                        'Published' => 'success',
                        'Scheduled' => 'warning',
                        default => 'gray',
                    }),
                TextColumn::make('published_at')->label('Publish date')->dateTime('j M Y, g:i A', $tz)->sortable()->placeholder('—'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(PageStatus::options())])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No blog posts yet')
            ->emptyStateDescription('Write guides and news for your customers. Posts appear at /blog/ once published.')
            ->paginated([25, 50]);
    }
}
