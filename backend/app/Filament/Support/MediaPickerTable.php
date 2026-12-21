<?php

namespace App\Filament\Support;

use App\Domain\Media\Models\Media;
use App\Domain\Media\Services\MediaService;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Image grid shown in the "Choose from media library" modal: folders, search and upload. */
final class MediaPickerTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->query(Media::query()->with('folder:id,path'))
            ->defaultSort('id', 'desc')
            ->columns([
                Stack::make([
                    ImageColumn::make('path')->label('')->disk(MediaService::DISK)->imageHeight(120)->width('100%')
                        ->extraImgAttributes(['style' => 'object-fit:cover;width:100%;border-radius:.5rem', 'loading' => 'lazy']),
                    TextColumn::make('original_name')->label('File')->searchable()->limit(28)->size('xs'),
                    TextColumn::make('folder.path')->label('Folder')->placeholder('(No folder)')->size('xs')->color('gray'),
                ])->space(1),
            ])
            ->contentGrid(['default' => 2, 'md' => 4, 'xl' => 6])
            ->filters([
                SelectFilter::make('folder')->label('Folder')
                    ->options(fn () => MediaOptions::folders(withNone: true))
                    ->query(fn (Builder $query, array $data) => match (true) {
                        ($data['value'] ?? null) === MediaOptions::NO_FOLDER => $query->whereNull('folder_id'),
                        filled($data['value'] ?? null) => $query->where('folder_id', (int) $data['value']),
                        default => $query,
                    }),
            ])
            ->headerActions([MediaUploadAction::make('upload_in_picker')])
            ->paginated([24, 48]);
    }
}
