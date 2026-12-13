<?php

namespace App\Filament\Resources\ShippingZones\RelationManagers;

use App\Domain\Shipping\Enums\ShippingCalculation;
use App\Domain\Shipping\Enums\ShippingMethodType;
use App\Domain\Shipping\Exceptions\ShippingRuleViolation;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\Models\ShippingMethodClassCost;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Services\ShippingService;
use App\Filament\Support\MoneyInput;
use App\Models\User;
use App\Support\Money\Money;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class MethodsRelationManager extends RelationManager
{
    protected static string $relationship = 'methods';

    protected static ?string $title = 'Delivery options';

    public function form(Schema $schema): Schema
    {
        $flat = fn (Get $get) => $get('type') === ShippingMethodType::FlatRate->value;
        $perClass = fn (Get $get) => $flat($get) && $get('calculation') === ShippingCalculation::PerClass->value;

        return $schema->components([
            Select::make('type')->required()->live()
                ->options(collect(ShippingMethodType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
            TextInput::make('title')->required()->maxLength(120)->helperText('Shown to customers, e.g. "Home delivery (1-2 days)".'),
            Select::make('calculation')->label('Charge')->visible($flat)->live()->default(ShippingCalculation::PerOrder->value)
                ->options(collect(ShippingCalculation::cases())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all()),
            MoneyInput::make('cost', 'Cost')->visible($flat)->default('0')
                ->helperText(fn (Get $get) => $perClass($get) ? 'Base cost added once per order.' : null),
            MoneyInput::make('no_class_cost', 'Cost for products with no class')->visible($perClass)->default('0'),
            Repeater::make('class_costs')->label('Cost per shipping class')->visible($perClass)
                ->defaultItems(0)->columns(2)->columnSpanFull()->addActionLabel('Add class cost')
                ->schema([
                    Select::make('shipping_class_id')->label('Class')->required()
                        ->options(fn () => ShippingClass::query()->orderBy('name')->pluck('name', 'id')->all()),
                    MoneyInput::make('cost', 'Cost')->required(),
                ]),
            MoneyInput::make('min_order_amount', 'Minimum order for free delivery')
                ->visible(fn (Get $get) => $get('type') === ShippingMethodType::FreeShipping->value)
                ->helperText('Leave empty to always offer free delivery in this zone.'),
            TextInput::make('sort_order')->numeric()->integer()->default(0),
            Toggle::make('is_active')->label('Active')->default(true),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->columns([
                TextColumn::make('title'),
                TextColumn::make('type')->badge()->formatStateUsing(fn (ShippingMethodType $state) => $state->label()),
                TextColumn::make('charge')->label('Charge')->state(fn (ShippingMethod $m) => self::describe($m)),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('sort_order')->label('Order'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add delivery option')
                    ->using(fn (array $data) => $this->save(null, $data)),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        $data['class_costs'] = ShippingMethodClassCost::query()->where('shipping_method_id', $data['id'])
                            ->get(['shipping_class_id', 'cost'])
                            ->map(fn (ShippingMethodClassCost $c) => ['shipping_class_id' => $c->shipping_class_id, 'cost' => Money::toDecimal($c->cost)])
                            ->all();

                        return $data;
                    })
                    ->using(fn (Model $record, array $data) => $this->save($record, $data)),
                Action::make('delete')->label('Delete')->color('danger')->icon(Heroicon::OutlinedTrash)
                    ->requiresConfirmation()
                    ->action(function (ShippingMethod $record) {
                        /** @var User $actor */
                        $actor = auth()->user();
                        app(ShippingService::class)->deleteMethod($record, $actor);
                        Notification::make()->success()->title('Delivery option deleted')->send();
                    }),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(?Model $record, array $data): ShippingMethod
    {
        /** @var ShippingZone $zone */
        $zone = $this->getOwnerRecord();
        /** @var User $actor */
        $actor = auth()->user();

        try {
            foreach (['cost', 'no_class_cost', 'min_order_amount'] as $field) {
                if (array_key_exists($field, $data)) {
                    $data[$field] = MoneyInput::toPaisa($data[$field]);
                }
            }
            $data['class_costs'] = array_values(array_map(fn (array $row) => [
                'shipping_class_id' => (int) ($row['shipping_class_id'] ?? 0),
                'cost' => MoneyInput::toPaisa($row['cost'] ?? null),
            ], (array) ($data['class_costs'] ?? [])));

            /** @var ShippingMethod|null $record */
            return app(ShippingService::class)->saveMethod($zone, $record, $data, $actor);
        } catch (ShippingRuleViolation|InvalidArgumentException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }

    private static function describe(ShippingMethod $method): string
    {
        return match (true) {
            $method->type === ShippingMethodType::FreeShipping => $method->min_order_amount === null
                ? 'Free' : 'Free from '.Money::format($method->min_order_amount),
            $method->type === ShippingMethodType::LocalPickup => 'Free',
            $method->calculation === ShippingCalculation::PerClass => Money::format($method->cost).' + per class',
            default => Money::format($method->cost),
        };
    }
}
