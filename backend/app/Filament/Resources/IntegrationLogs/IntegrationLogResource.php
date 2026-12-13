<?php

namespace App\Filament\Resources\IntegrationLogs;

use App\Domain\Integrations\Models\IntegrationLog;
use App\Domain\Integrations\Services\IntegrationCatalog;
use App\Filament\Resources\IntegrationLogs\Pages\ListIntegrationLogs;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Read-only "Sync logs" of calls to and from providers. */
class IntegrationLogResource extends Resource
{
    protected static ?string $model = IntegrationLog::class;

    protected static ?string $slug = 'integrations/logs';

    protected static ?string $navigationLabel = 'Sync logs';

    protected static ?string $pluralModelLabel = 'sync logs';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Integrations';

    protected static ?int $navigationSort = 9;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                TextColumn::make('provider')->formatStateUsing(fn (string $state) => IntegrationCatalog::find($state)->label ?? $state),
                TextColumn::make('action'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'success' ? 'success' : 'danger'),
                TextColumn::make('message')->limit(80)->wrap(),
            ])
            ->filters([
                SelectFilter::make('provider')->options(fn () => collect(IntegrationCatalog::all())->map->label->all()),
                SelectFilter::make('status')->options(['success' => 'Success', 'failed' => 'Failed']),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => ListIntegrationLogs::route('/')];
    }
}
