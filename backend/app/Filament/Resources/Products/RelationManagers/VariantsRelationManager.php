<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\Permission;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Support\MoneyInput;
use App\Models\User;
use App\Support\Money\Money;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Variants are never created or deleted here directly: simple products and
 * bundles have one, variable products use "Generate variants". Deactivate a
 * variant instead of deleting it (orders will reference it).
 */
class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    public function form(Schema $schema): Schema
    {
        $canCost = fn () => auth()->user()?->can(Permission::PricesViewCost->value) ?? false;

        return $schema->columns(2)->components([
            TextInput::make('sku')->label('SKU')->required()->maxLength(64),
            TextInput::make('barcode')->maxLength(64),
            MoneyInput::make('regular_price', 'Regular price')->required(),
            MoneyInput::make('sale_price', 'Sale price'),
            DateTimePicker::make('sale_starts_at')->label('Sale starts')->timezone((string) config('store.display_timezone'))->seconds(false)
                ->helperText('Optional. Empty = the sale price applies now.'),
            DateTimePicker::make('sale_ends_at')->label('Sale ends')->timezone((string) config('store.display_timezone'))->seconds(false)
                ->helperText('Optional. Empty = until you remove the sale price.'),
            MoneyInput::make('cost_price', 'Cost price')->visible($canCost),
            Select::make('stock_status')->options(ProductForm::enumOptions(StockStatus::cases()))->required(),
            TextInput::make('weight_grams')->label('Weight (g)')->numeric()->integer()->minValue(0),
            Toggle::make('is_active')->label('Active'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('sku')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('attributeValues.attribute'))
            ->columns([
                TextColumn::make('sku')->label('SKU')->searchable(),
                TextColumn::make('options')->label('Options')
                    ->state(fn (ProductVariant $v) => $v->attributeValues
                        ->map(fn (AttributeValue $value) => $value->attribute->name.': '.$value->label)
                        ->implode(' / ') ?: '—'),
                TextColumn::make('regular_price')->label('Regular')->formatStateUsing(fn (int $state) => Money::format($state)),
                TextColumn::make('sale_price')->label('Sale')->formatStateUsing(fn (?int $state) => $state === null ? '—' : Money::format($state))
                    ->description(fn (ProductVariant $record) => self::saleSchedule($record)),
                TextColumn::make('stock_status')->label('Stock')->badge()
                    ->formatStateUsing(fn (StockStatus $state) => $state->label())
                    ->color(fn (StockStatus $state) => $state === StockStatus::InStock ? 'success' : 'danger'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->headerActions([$this->generateAction()])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data): array {
                        unset($data['cost_price']);
                        if (auth()->user()?->can(Permission::PricesViewCost->value)) {
                            $data['cost_price'] = ProductVariant::query()->whereKey($data['id'])->value('cost_price');
                        }

                        return $data;
                    })
                    ->using(fn (Model $record, array $data) => $this->saveVariant($record, $data)),
            ])
            ->paginated([25, 50, 100]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function saveVariant(Model $record, array $data): Model
    {
        /** @var ProductVariant $record */
        /** @var User $actor */
        $actor = auth()->user();

        try {
            foreach (['regular_price', 'sale_price', 'cost_price'] as $field) {
                if (array_key_exists($field, $data)) {
                    $data[$field] = MoneyInput::toPaisa($data[$field]);
                }
            }

            return app(ProductService::class)->updateVariant($record, $data, $actor);
        } catch (ProductRuleViolation|InvalidArgumentException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }

    private function generateAction(): Action
    {
        return Action::make('generate')
            ->label('Generate variants')
            ->icon('heroicon-o-sparkles')
            ->visible(function (): bool {
                /** @var Product $product */
                $product = $this->getOwnerRecord();

                return $product->type === ProductType::Variable
                    && (auth()->user()?->can(Permission::CatalogManage->value) ?? false)
                    && (auth()->user()?->can(Permission::PricesManage->value) ?? false);
            })
            ->modalDescription('Creates one variant for every combination of the values you tick. Existing variants, their SKUs and prices are not changed.')
            ->schema(fn () => [
                ...Attribute::query()->where('is_variation', true)->with('values')->orderBy('sort_order')->get()
                    ->map(fn (Attribute $attribute) => CheckboxList::make('selection.'.$attribute->id)
                        ->label($attribute->name)
                        ->options($attribute->values->pluck('label', 'id')->all())
                        ->columns(4))
                    ->all(),
                MoneyInput::make('regular_price', 'Regular price for new variants')->required(),
                Toggle::make('confirm_large')->label('Yes, create more than '.ProductService::GENERATOR_WARN_ABOVE.' variants'),
            ])
            ->action(function (array $data) {
                /** @var Product $product */
                $product = $this->getOwnerRecord();
                /** @var User $actor */
                $actor = auth()->user();
                $selection = [];
                foreach ((array) ($data['selection'] ?? []) as $attributeId => $ids) {
                    $selection[(int) $attributeId] = array_map('intval', (array) $ids);
                }

                try {
                    $result = app(ProductService::class)->generateVariants(
                        $product,
                        $selection,
                        (int) MoneyInput::toPaisa($data['regular_price'] ?? null),
                        $actor,
                        (bool) ($data['confirm_large'] ?? false),
                    );
                } catch (ProductRuleViolation|InvalidArgumentException $e) {
                    Notification::make()->danger()->title($e->getMessage())->send();

                    throw new Halt;
                }

                Notification::make()->success()
                    ->title(count($result->createdSkus).' variants created'.($result->skippedExisting > 0 ? ", {$result->skippedExisting} already existed" : ''))
                    ->send();
            });
    }

    /** Short note under the sale price: when it runs, or that it has ended. */
    private static function saleSchedule(ProductVariant $v): ?string
    {
        if ($v->sale_price === null) {
            return null;
        }
        $tz = (string) config('store.display_timezone');
        if ($v->saleActive()) {
            return $v->sale_ends_at ? 'until '.$v->sale_ends_at->setTimezone($tz)->format('j M, g:i A') : null;
        }

        return $v->sale_starts_at?->isFuture() ? 'from '.$v->sale_starts_at->setTimezone($tz)->format('j M, g:i A') : 'ended';
    }
}
