<?php

namespace App\Filament\Resources\Products\Tables;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Support\Money\Money;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with('primaryCategory:id,path'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable()
                    ->description(fn (Product $p) => $p->product_code),
                TextColumn::make('type')->formatStateUsing(fn (ProductType $state) => ucfirst($state->value))->badge(),
                TextColumn::make('status')->formatStateUsing(fn (ProductStatus $state) => $state->label())->badge()
                    ->color(fn (ProductStatus $state) => match ($state) {
                        ProductStatus::Active => 'success',
                        ProductStatus::Draft => 'gray',
                        ProductStatus::Archived => 'warning',
                    }),
                TextColumn::make('min_price')->label('Price')->sortable()
                    ->formatStateUsing(fn (Product $record) => self::priceRange($record)),
                TextColumn::make('primaryCategory.path')->label('Category')->toggleable(),
                IconColumn::make('is_featured')->label('Featured')->boolean()->toggleable(),
                TextColumn::make('updated_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->options(ProductForm::enumOptions(ProductStatus::cases())),
                SelectFilter::make('type')->options(ProductForm::enumOptions(ProductType::cases())),
                SelectFilter::make('category')->label('Category')
                    ->options(fn () => Category::query()->orderBy('path')->pluck('path', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when($data['value'] ?? null,
                        fn (Builder $q, $id) => $q->whereHas('categories', fn ($c) => $c->whereKey($id)))),
                Filter::make('out_of_stock')->label('Has out-of-stock variants')
                    ->query(fn (Builder $query) => $query->whereHas('variants',
                        fn (Builder $query) => $query->where('stock_status', StockStatus::OutOfStock->value))),
            ])
            ->recordActions([EditAction::make()])
            ->paginated([25, 50, 100]);
    }

    private static function priceRange(Product $product): string
    {
        if ($product->min_price === null) {
            return '—';
        }

        return $product->min_price === $product->max_price
            ? Money::format($product->min_price)
            : Money::format($product->min_price).' – '.Money::format((int) $product->max_price);
    }
}
