<?php

namespace App\Filament\Resources\Media;

use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaFolder;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Support\MediaOptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use UnitEnum;

class MediaResource extends Resource
{
    protected static ?string $model = Media::class;

    protected static ?string $slug = 'media';

    protected static ?string $modelLabel = 'image';

    protected static ?string $pluralModelLabel = 'media library';

    protected static ?string $navigationLabel = 'Media library';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhoto;

    protected static string|UnitEnum|null $navigationGroup = 'Media';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('folder_id')->label('Folder')->options(fn () => MediaOptions::folders())->placeholder('(No folder)')->searchable(),
            TextInput::make('alt_text')->label('Default alt text')->maxLength(191)
                ->helperText('Describe what the image shows. Products can override it.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query, $livewire) => ($livewire instanceof ListMedia ? $livewire->applyFolder($query) : $query)
                ->with('folder:id,path'))
            // Thumbnail grid like the FlowTech media library.
            ->contentGrid(['default' => 2, 'md' => 3, 'xl' => 4, '2xl' => 5])
            ->columns([
                Stack::make([
                    ImageColumn::make('path')->label('')->disk(MediaService::DISK)
                        ->imageHeight(140)->imageWidth('100%')->extraAttributes(['style' => 'width:100%'])
                        ->extraImgAttributes(fn (Media $m) => ['alt' => $m->alt_text ?: $m->original_name, 'loading' => 'lazy', 'style' => 'width:100%;height:140px;object-fit:cover;border-radius:.5rem']),
                    TextColumn::make('original_name')->label('File')->searchable()->limit(28)->weight('medium')->size('sm'),
                    TextColumn::make('dimensions')->label('Size')->size('xs')->color('gray')
                        ->state(fn (Media $m) => $m->width.'×'.$m->height.' · '.number_format($m->size_bytes / 1024).' KB'),
                    TextColumn::make('folder.path')->label('Folder')->size('xs')->color('gray')->placeholder('No folder')
                        ->icon(Heroicon::OutlinedFolder),
                ])->space(1),
            ])
            ->recordActions([
                EditAction::make()->label('Edit / move')->iconButton()->tooltip('Edit alt text or move'),
                Action::make('delete')->label('Delete')->color('danger')->icon(Heroicon::OutlinedTrash)->iconButton()->tooltip('Delete')
                    ->requiresConfirmation()
                    ->visible(fn (Media $record) => auth()->user()?->can('delete', $record) ?? false)
                    ->action(function (Media $record) {
                        try {
                            app(MediaService::class)->delete($record);
                        } catch (MediaRuleViolation $e) {
                            Notification::make()->danger()->title($e->getMessage())->send();

                            throw new Halt;
                        }
                        Notification::make()->success()->title('Image deleted')->send();
                    }),
            ])
            ->toolbarActions([
                BulkAction::make('move')->label('Move to folder')->icon(Heroicon::OutlinedFolderArrowDown)
                    ->visible(fn () => auth()->user()?->can('create', Media::class) ?? false)
                    ->schema([
                        Select::make('folder_id')->label('Folder')->options(fn () => MediaOptions::folders())
                            ->placeholder('(No folder)')->searchable(),
                    ])
                    ->action(function (Collection $records, array $data) {
                        $target = filled($data['folder_id'] ?? null) ? (int) $data['folder_id'] : null;
                        abort_if($target !== null && ! MediaFolder::query()->whereKey($target)->exists(), 422);
                        $moved = 0;
                        foreach ($records as $media) {
                            if (auth()->user()?->can('update', $media)) {
                                $media->update(['folder_id' => $target]);
                                $moved++;
                            }
                        }
                        Notification::make()->success()->title("Moved {$moved} file(s)")->send();
                    })
                    ->deselectRecordsAfterCompletion(),
            ])
            ->paginated([24, 48, 96]);
    }

    public static function getPages(): array
    {
        return ['index' => ListMedia::route('/')];
    }
}
