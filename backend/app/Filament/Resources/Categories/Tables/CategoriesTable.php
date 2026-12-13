<?php

namespace App\Filament\Resources\Categories\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CategoriesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('path')
            ->columns([
                TextColumn::make('name')->searchable()
                    ->description(fn ($record) => '/'.$record->path.'/'),
                TextColumn::make('depth')->label('Level')->sortable(),
                TextColumn::make('sort_order')->label('Order')->sortable(),
                IconColumn::make('is_active')->label('Visible')->boolean(),
                TextColumn::make('updated_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('depth')->label('Level')->options([1 => 'Category', 2 => 'Sub-category', 3 => 'Child category']),
                TernaryFilter::make('is_active')->label('Visible'),
            ])
            ->recordActions([EditAction::make()])
            ->paginated([25, 50, 100]);
    }
}
