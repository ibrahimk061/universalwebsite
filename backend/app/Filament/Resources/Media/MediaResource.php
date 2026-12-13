<?php

namespace App\Filament\Resources\Media;

use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Support\MediaOptions;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with('folder:id,path'))
            ->columns([
                ImageColumn::make('path')->label('')->disk(MediaService::DISK)->square()->size(56),
                TextColumn::make('original_name')->label('File')->searchable()->limit(40)
                    ->description(fn (Media $m) => $m->alt_text),
                TextColumn::make('folder.path')->label('Folder')->placeholder('(No folder)'),
                TextColumn::make('dimensions')->label('Size')
                    ->state(fn (Media $m) => $m->width.'×'.$m->height.' · '.number_format($m->size_bytes / 1024).' KB'),
                TextColumn::make('created_at')->label('Uploaded')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('folder')->label('Folder')
                    ->options(fn () => MediaOptions::folders(withNone: true))
                    ->query(fn (Builder $query, array $data) => match (true) {
                        ($data['value'] ?? null) === MediaOptions::NO_FOLDER => $query->whereNull('folder_id'),
                        filled($data['value'] ?? null) => $query->where('folder_id', (int) $data['value']),
                        default => $query,
                    }),
            ])
            ->recordActions([
                EditAction::make()->label('Edit / move'),
                Action::make('delete')->label('Delete')->color('danger')->icon(Heroicon::OutlinedTrash)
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
            ->paginated([24, 48, 96]);
    }

    public static function getPages(): array
    {
        return ['index' => ListMedia::route('/')];
    }
}
