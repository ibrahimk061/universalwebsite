<?php

namespace App\Filament\Resources\Media\Pages;

use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaFolder;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\Media\MediaResource;
use App\Filament\Support\MediaOptions;
use App\Filament\Support\MediaUploadAction;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

/**
 * Media library in the FlowTech layout: folders panel on the left
 * (new / rename / delete), thumbnail grid on the right.
 */
class ListMedia extends ListRecords
{
    protected static string $resource = MediaResource::class;

    /** 'all', 'none' (no folder) or a folder id. */
    #[Url]
    public string $folder = 'all';

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(['default' => 1, 'lg' => 12])->schema([
                View::make('filament.media.folder-panel')->columnSpan(['default' => 1, 'lg' => 3]),
                Group::make([EmbeddedTable::make()])->columnSpan(['default' => 1, 'lg' => 9]),
            ]),
        ]);
    }

    public function selectFolder(string $folder): void
    {
        $this->folder = $folder === MediaOptions::NO_FOLDER || ctype_digit($folder) ? $folder : 'all';
        $this->resetPage();
        $this->deselectAllTableRecords();
    }

    /** Applied to the table query by MediaResource. */
    public function applyFolder(Builder $query): Builder
    {
        return match (true) {
            $this->folder === MediaOptions::NO_FOLDER => $query->whereNull('folder_id'),
            ctype_digit($this->folder) => $query->where('folder_id', (int) $this->folder),
            default => $query,
        };
    }

    /** @return array{all: int, none: int, folders: list<array{id: int, name: string, depth: int, count: int}>} */
    public function folderTree(): array
    {
        $folders = MediaFolder::query()->withCount('media')->orderBy('path')->get();

        return [
            'all' => Media::query()->count(),
            'none' => Media::query()->whereNull('folder_id')->count(),
            'folders' => $folders->map(fn (MediaFolder $f) => ['id' => $f->id, 'name' => $f->name, 'depth' => $f->depth(), 'count' => (int) $f->media_count])->all(),
        ];
    }

    public function currentFolderId(): ?int
    {
        return ctype_digit($this->folder) ? (int) $this->folder : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            MediaUploadAction::make()->fillForm(fn () => ['folder_id' => $this->currentFolderId()]),
        ];
    }

    public function newFolderAction(): Action
    {
        return Action::make('newFolder')->label('New folder')->icon(Heroicon::OutlinedFolderPlus)
            ->visible(fn () => auth()->user()?->can('create', MediaFolder::class) ?? false)
            ->fillForm(fn () => ['parent_id' => $this->currentFolderId()])
            ->schema([
                TextInput::make('name')->required()->maxLength(120),
                Select::make('parent_id')->label('Inside folder')->options(fn () => MediaOptions::folders())
                    ->placeholder('(Top level)')->searchable(),
            ])
            ->action(function (array $data) {
                $folder = self::attempt(fn () => app(MediaService::class)
                    ->createFolder($data['name'], filled($data['parent_id'] ?? null) ? (int) $data['parent_id'] : null), 'Folder created');
                $this->selectFolder((string) $folder->id);
            });
    }

    public function renameFolderAction(): Action
    {
        return Action::make('renameFolder')->label('Rename folder')->icon(Heroicon::OutlinedPencil)
            ->fillForm(fn (array $arguments) => ['name' => MediaFolder::query()->find($arguments['folder'] ?? 0)?->name])
            ->schema([TextInput::make('name')->required()->maxLength(120)])
            ->action(function (array $data, array $arguments) {
                $folder = MediaFolder::query()->findOrFail($arguments['folder'] ?? 0);
                abort_unless(auth()->user()?->can('update', $folder), 403);
                self::attempt(fn () => app(MediaService::class)->renameFolder($folder, $data['name']), 'Folder renamed');
            });
    }

    public function deleteFolderAction(): Action
    {
        return Action::make('deleteFolder')->label('Delete folder')->color('danger')->icon(Heroicon::OutlinedTrash)
            ->requiresConfirmation()->modalDescription('Only empty folders can be deleted.')
            ->action(function (array $arguments) {
                $folder = MediaFolder::query()->findOrFail($arguments['folder'] ?? 0);
                abort_unless(auth()->user()?->can('delete', $folder), 403);
                self::attempt(fn () => app(MediaService::class)->deleteFolder($folder), 'Folder deleted');
                if ($this->folder === (string) $folder->id) {
                    $this->selectFolder('all');
                }
            });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $fn
     * @return T
     */
    private static function attempt(callable $fn, string $done): mixed
    {
        try {
            $result = $fn();
        } catch (MediaRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
        Notification::make()->success()->title($done)->send();

        return $result;
    }
}
