<?php

namespace App\Filament\Resources\ShippingClasses;

use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Shipping\Services\ShippingService;
use App\Filament\Resources\ShippingClasses\Pages\ManageShippingClasses;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ShippingClassResource extends Resource
{
    protected static ?string $model = ShippingClass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Delivery';

    protected static ?int $navigationSort = 2;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(120)->placeholder('e.g. Bulky items'),
            TextInput::make('slug')->maxLength(120)->helperText('Leave empty to generate from the name.'),
            TextInput::make('description')->maxLength(255)->columnSpanFull(),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('products'))
            ->columns([
                TextColumn::make('name')->searchable()->description(fn (ShippingClass $c) => $c->description),
                TextColumn::make('slug'),
                TextColumn::make('products_count')->label('Products'),
            ])
            ->recordActions([
                EditAction::make()->using(function (ShippingClass $record, array $data) {
                    /** @var User $actor */
                    $actor = auth()->user();

                    return ManageShippingClasses::guard(fn () => app(ShippingService::class)->saveClass($record, $data, $actor));
                }),
                Action::make('delete')->label('Delete')->color('danger')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()
                    ->modalDescription('Products in this class will have no class, and their delivery options use the "no class" cost.')
                    ->action(function (ShippingClass $record) {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(ShippingService::class)->deleteClass($record, $actor);
                        Notification::make()->success()->title('Shipping class deleted')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageShippingClasses::route('/')];
    }
}
