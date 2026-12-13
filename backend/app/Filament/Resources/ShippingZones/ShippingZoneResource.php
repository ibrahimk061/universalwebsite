<?php

namespace App\Filament\Resources\ShippingZones;

use App\Domain\Shipping\Exceptions\ShippingRuleViolation;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Models\ShippingZoneRegion;
use App\Domain\Shipping\Services\BangladeshGeo;
use App\Domain\Shipping\Services\ShippingService;
use App\Filament\Resources\ShippingZones\Pages\CreateShippingZone;
use App\Filament\Resources\ShippingZones\Pages\EditShippingZone;
use App\Filament\Resources\ShippingZones\Pages\ListShippingZones;
use App\Filament\Resources\ShippingZones\RelationManagers\MethodsRelationManager;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Delivery zones (owner decision D-5, FlowTech model): which districts or
 * police stations a zone covers, and its delivery options.
 */
class ShippingZoneResource extends Resource
{
    protected static ?string $model = ShippingZone::class;

    protected static ?string $slug = 'delivery-zones';

    protected static ?string $modelLabel = 'delivery zone';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Delivery';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(120)->placeholder('e.g. Inside Dhaka'),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
            Toggle::make('is_active')->label('Active')->default(true),
            Toggle::make('is_catch_all')->label('Everywhere else')->live()
                ->helperText('Covers every district and police station that is not in another zone.'),
            Repeater::make('regions')->label('Districts and police stations')
                ->hidden(fn (Get $get) => (bool) $get('is_catch_all'))
                ->defaultItems(0)->addActionLabel('Add district')->columns(2)->columnSpanFull()
                ->schema([
                    Select::make('district')->required()->searchable()->live()
                        ->options(fn () => array_combine(BangladeshGeo::districts(), BangladeshGeo::districts())),
                    Select::make('police_station')->label('Police station')->searchable()
                        ->placeholder('Whole district')
                        ->options(function (Get $get): array {
                            $stations = BangladeshGeo::all()[(string) $get('district')] ?? [];

                            return array_combine($stations, $stations) ?: [];
                        }),
                ]),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['regions', 'methods']))
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('coverage')->label('Covers')
                    ->state(fn (ShippingZone $z) => $z->is_catch_all ? 'Everywhere else' : $z->regions_count.' areas'),
                TextColumn::make('methods_count')->label('Options'),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('sort_order')->label('Order')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('delete')->label('Delete')->color('danger')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()
                    ->modalDescription('Deletes the zone and its delivery options. Customers in its areas fall back to "Everywhere else", if you have it.')
                    ->visible(fn (ShippingZone $record) => auth()->user()?->can('delete', $record) ?? false)
                    ->action(function (ShippingZone $record) {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(ShippingService::class)->deleteZone($record, $actor);
                        Notification::make()->success()->title('Zone deleted')->send();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [MethodsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListShippingZones::route('/'),
            'create' => CreateShippingZone::route('/create'),
            'edit' => EditShippingZone::route('/{record}/edit'),
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     * @return array<string, mixed>
     */
    public static function toService(array $form): array
    {
        return [
            'name' => $form['name'] ?? null,
            'sort_order' => (int) ($form['sort_order'] ?? 0),
            'is_active' => (bool) ($form['is_active'] ?? true),
            'is_catch_all' => (bool) ($form['is_catch_all'] ?? false),
            'regions' => ($form['is_catch_all'] ?? false) ? [] : array_values(array_map(fn (array $row) => [
                'district' => $row['district'] ?? null,
                'police_station' => $row['police_station'] ?? '',
            ], (array) ($form['regions'] ?? []))),
        ];
    }

    /**
     * @return list<array{district: string, police_station: string|null}>
     */
    public static function regionsForForm(ShippingZone $zone): array
    {
        return $zone->regions()->orderBy('district')->orderBy('police_station')->get()
            ->map(fn (ShippingZoneRegion $r) => ['district' => $r->district, 'police_station' => $r->police_station === '' ? null : $r->police_station])
            ->values()->all();
    }

    public static function toValidation(ShippingRuleViolation $e): ValidationException
    {
        return ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
    }
}
