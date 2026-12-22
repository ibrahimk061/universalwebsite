<?php

namespace App\Filament\Resources\MediaFolders;

use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\MediaFolder;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\MediaFolders\Pages\ManageMediaFolders;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class MediaFolderResource extends Resource
{
    protected static ?string $model = MediaFolder::class;

    protected static ?string $modelLabel = 'folder';

    protected static ?string $navigationLabel = 'Folders';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static string|UnitEnum|null $navigationGroup = 'Media';

    protected static ?int $navigationSort = 2;

    /** Folders are managed in the Media library page's folder panel (FlowTech layout); this page stays reachable by URL. */
    protected static bool $shouldRegisterNavigation = false;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('path')
            ->columns([
                TextColumn::make('path')->label('Folder')->searchable(),
                TextColumn::make('media_count')->counts('media')->label('Images'),
            ])
            ->recordActions([
                Action::make('rename')->icon(Heroicon::OutlinedPencil)
                    ->visible(fn (MediaFolder $record) => auth()->user()?->can('update', $record) ?? false)
                    ->fillForm(fn (MediaFolder $record) => ['name' => $record->name])
                    ->schema([TextInput::make('name')->required()->maxLength(120)])
                    ->action(fn (MediaFolder $record, array $data) => self::attempt(fn () => app(MediaService::class)->renameFolder($record, $data['name']))),
                Action::make('delete')->color('danger')->icon(Heroicon::OutlinedTrash)->requiresConfirmation()
                    ->visible(fn (MediaFolder $record) => auth()->user()?->can('delete', $record) ?? false)
                    ->action(fn (MediaFolder $record) => self::attempt(fn () => app(MediaService::class)->deleteFolder($record))),
            ]);
    }

    public static function attempt(callable $fn): void
    {
        try {
            $fn();
        } catch (MediaRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
        Notification::make()->success()->title('Saved')->send();
    }

    public static function getPages(): array
    {
        return ['index' => ManageMediaFolders::route('/')];
    }
}
