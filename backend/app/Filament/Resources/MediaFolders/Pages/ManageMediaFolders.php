<?php

namespace App\Filament\Resources\MediaFolders\Pages;

use App\Domain\Media\Models\MediaFolder;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\MediaFolders\MediaFolderResource;
use App\Filament\Support\MediaOptions;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageMediaFolders extends ManageRecords
{
    protected static string $resource = MediaFolderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newFolder')->label('New folder')->icon(Heroicon::OutlinedFolderPlus)
                ->visible(fn () => auth()->user()?->can('create', MediaFolder::class) ?? false)
                ->schema([
                    TextInput::make('name')->required()->maxLength(120),
                    Select::make('parent_id')->label('Inside folder')->options(fn () => MediaOptions::folders())
                        ->placeholder('(Top level)')->searchable(),
                ])
                ->action(fn (array $data) => MediaFolderResource::attempt(fn () => app(MediaService::class)
                    ->createFolder($data['name'], filled($data['parent_id'] ?? null) ? (int) $data['parent_id'] : null))),
        ];
    }
}
