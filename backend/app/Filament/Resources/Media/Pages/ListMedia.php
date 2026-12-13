<?php

namespace App\Filament\Resources\Media\Pages;

use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\Media\MediaResource;
use App\Filament\Support\MediaOptions;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload')->label('Upload images')->icon(Heroicon::OutlinedArrowUpTray)
                ->visible(fn () => auth()->user()?->can('create', Media::class) ?? false)
                ->schema([
                    Select::make('folder_id')->label('Folder')->options(fn () => MediaOptions::folders())
                        ->placeholder('(No folder)')->searchable(),
                    FileUpload::make('files')->label('Images')->required()->multiple()->maxFiles(50)
                        ->image()->disk(MediaService::DISK)->directory(fn () => 'media/'.now()->format('Y/m'))->visibility('public')
                        ->maxSize(MediaService::MAX_KB)->acceptedFileTypes(MediaService::ALLOWED_MIME)
                        ->storeFileNamesIn('original_names'),
                    TextInput::make('alt_text')->label('Alt text for all (optional)')->maxLength(191),
                ])
                ->action(function (array $data) {
                    /** @var User $actor */
                    $actor = auth()->user();
                    $names = (array) ($data['original_names'] ?? []);
                    $folderId = filled($data['folder_id'] ?? null) ? (int) $data['folder_id'] : null;
                    $ok = 0;
                    $failed = [];

                    foreach ((array) $data['files'] as $path) {
                        try {
                            app(MediaService::class)->registerUpload($path, (string) ($names[$path] ?? basename($path)), $folderId, $data['alt_text'] ?? null, $actor);
                            $ok++;
                        } catch (MediaRuleViolation $e) {
                            $failed[] = ($names[$path] ?? basename($path)).': '.$e->getMessage();
                        }
                    }

                    Notification::make()
                        ->{$failed === [] ? 'success' : 'warning'}()
                        ->title("{$ok} image(s) uploaded".($failed === [] ? '' : ', '.count($failed).' failed'))
                        ->body($failed === [] ? null : implode("\n", $failed))
                        ->send();
                }),
        ];
    }
}
