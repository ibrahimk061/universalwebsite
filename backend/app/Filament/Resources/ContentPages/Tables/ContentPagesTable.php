<?php

namespace App\Filament\Resources\ContentPages\Tables;

use App\Domain\Content\Enums\PageStatus;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ContentPagesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('title')
            ->columns([
                TextColumn::make('title')->searchable()->sortable()
                    ->description(fn ($record) => '/'.$record->slug.'/'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (PageStatus $state) => $state->label())
                    ->color(fn (PageStatus $state) => $state === PageStatus::Published ? 'success' : 'gray'),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(PageStatus::options())])
            ->recordActions([EditAction::make()])
            ->emptyStateHeading('No pages yet')
            ->emptyStateDescription('Add your delivery, return, privacy and terms pages here, then link them from Appearance → Menus (footer).')
            ->paginated([25, 50]);
    }
}
