<?php

namespace App\Filament\Resources\VatRates;

use App\Domain\Tax\Models\VatRate;
use App\Domain\Tax\Services\VatService;
use App\Filament\Resources\VatRates\Pages\ManageVatRates;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * VAT rates (D-12): prices are VAT-exclusive; the product's rate (or the
 * default) is added at checkout and shown on the invoice. Owner only.
 */
class VatRateResource extends Resource
{
    protected static ?string $model = VatRate::class;

    protected static ?string $slug = 'settings/vat-rates';

    protected static ?string $modelLabel = 'VAT rate';

    protected static ?string $navigationLabel = 'VAT rates';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(80)->placeholder('e.g. Standard VAT'),
            TextInput::make('rate')->label('Rate')->suffix('%')->required()
                ->regex('/^\d{1,3}(\.\d{1,2})?$/')->validationMessages(['regex' => 'Enter a rate like 15 or 7.5.']),
            Toggle::make('is_default')->label('Default for products without their own rate'),
            Toggle::make('is_active')->label('Active')->default(true),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('products'))
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('rate_bp')->label('Rate')->formatStateUsing(fn (VatRate $record) => $record->percent().'%'),
                IconColumn::make('is_default')->label('Default')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('products_count')->label('Products with this rate'),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data) => [...$data, 'rate' => VatRate::query()->find($data['id'])?->percent()])
                    ->using(fn (VatRate $record, array $data) => ManageVatRates::guard(
                        fn () => app(VatService::class)->save($record, $data, self::actor()))),
                Action::make('delete')->label('Delete')->color('danger')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()
                    ->action(function (VatRate $record) {
                        ManageVatRates::guard(fn () => app(VatService::class)->delete($record, self::actor()));
                        Notification::make()->success()->title('VAT rate deleted')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageVatRates::route('/')];
    }

    public static function actor(): User
    {
        /** @var User $actor */
        $actor = auth()->user();

        return $actor;
    }
}
