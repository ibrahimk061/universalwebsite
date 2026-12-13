<?php

namespace App\Filament\Resources\Stock;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\StockStatusService;
use App\Domain\Identity\Enums\Permission;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Stock\Pages\ListStock;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Stock status board: one row per variant, quick in/out-of-stock toggle and
 * bulk actions. Open to anyone with stock_status.manage (Owner, Manager,
 * Order & Support); it never edits anything else on the variant.
 */
class StockResource extends Resource
{
    protected static ?string $model = ProductVariant::class;

    protected static ?string $slug = 'stock';

    protected static ?string $modelLabel = 'variant';

    protected static ?string $pluralModelLabel = 'stock status';

    protected static ?string $navigationLabel = 'Stock status';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?int $navigationSort = 2;

    public static function canViewAny(): bool
    {
        return self::mayChange();
    }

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

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product:id,name,status,product_code', 'attributeValues.attribute']))
            ->columns([
                TextColumn::make('product.name')->label('Product')->searchable()->limit(50)
                    ->description(fn (ProductVariant $v) => self::options($v)),
                TextColumn::make('sku')->label('SKU')->searchable()->copyable(),
                TextColumn::make('stock_status')->label('Stock')->badge()
                    ->formatStateUsing(fn (StockStatus $state) => $state->label())
                    ->color(fn (StockStatus $state) => $state === StockStatus::InStock ? 'success' : 'danger'),
                TextColumn::make('product.status')->label('Product status')->badge()
                    ->formatStateUsing(fn (ProductStatus $state) => $state->label())->toggleable(),
                IconColumn::make('is_active')->label('Active')->boolean()->toggleable(),
                TextColumn::make('updated_at')->label('Updated')->since()->sortable()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('stock_status')->label('Stock')
                    ->options(ProductForm::enumOptions(StockStatus::cases())),
                SelectFilter::make('product_status')->label('Product status')
                    ->options(ProductForm::enumOptions(ProductStatus::cases()))
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $query, $status) => $query->whereHas('product', fn (Builder $query) => $query->where('status', $status)))),
                SelectFilter::make('category')->label('Category')
                    ->options(fn () => Category::query()->orderBy('path')->pluck('path', 'id')->all())
                    ->searchable()
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $query, $id) => $query->whereHas('product.categories', fn (Builder $query) => $query->whereKey($id)))),
            ])
            ->recordActions([
                Action::make('toggleStock')
                    ->label(fn (ProductVariant $record) => $record->stock_status === StockStatus::InStock ? 'Mark out of stock' : 'Mark in stock')
                    ->icon(fn (ProductVariant $record) => $record->stock_status === StockStatus::InStock ? Heroicon::OutlinedXCircle : Heroicon::OutlinedCheckCircle)
                    ->color(fn (ProductVariant $record) => $record->stock_status === StockStatus::InStock ? 'danger' : 'success')
                    ->action(function (ProductVariant $record) {
                        $target = $record->stock_status === StockStatus::InStock ? StockStatus::OutOfStock : StockStatus::InStock;
                        self::run(fn (User $actor) => app(StockStatusService::class)->set($record, $target, $actor));
                        Notification::make()->success()->title("{$record->sku}: {$target->label()}")->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::bulk('markInStock', StockStatus::InStock),
                    self::bulk('markOutOfStock', StockStatus::OutOfStock),
                ]),
            ])
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStock::route('/')];
    }

    private static function bulk(string $name, StockStatus $status): BulkAction
    {
        return BulkAction::make($name)
            ->label('Mark '.strtolower($status->label()))
            ->icon($status === StockStatus::InStock ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedXCircle)
            ->color($status === StockStatus::InStock ? 'success' : 'danger')
            ->requiresConfirmation()
            ->modalDescription('Only the stock status of the selected variants changes. Each change is recorded in the activity log.')
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($status) {
                $result = self::run(fn (User $actor) => app(StockStatusService::class)
                    ->bulkSet($records->modelKeys(), $status, $actor));

                $notification = Notification::make()->title($result->summary());
                if ($result->failed === []) {
                    $notification->success();
                } else {
                    $notification->warning()->body(implode("\n", array_slice($result->failed, 0, 10)))->persistent();
                }
                $notification->send();
            });
    }

    /**
     * @template T
     *
     * @param  callable(User): T  $callback
     * @return T
     */
    private static function run(callable $callback): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return $callback($actor);
        } catch (ProductRuleViolation $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            throw new Halt;
        }
    }

    private static function options(ProductVariant $variant): string
    {
        return $variant->attributeValues
            ->map(fn (AttributeValue $value) => $value->attribute->name.': '.$value->label)
            ->implode(' / ');
    }

    private static function mayChange(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->is_staff && $user->is_active
            && $user->can(Permission::StockStatusManage->value);
    }
}
