<?php

namespace App\Filament\Resources\Products\Tables;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Models\User;
use App\Support\Money\Money;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['primaryCategory:id,path', 'brand:id,name', 'images' => fn ($q) => $q->with('media:id,disk,path')])
                ->withCount(['variants', 'variants as out_of_stock_count' => fn (Builder $q) => $q->where('stock_status', StockStatus::OutOfStock->value)]))
            ->columns([
                ImageColumn::make('image')->label('')->disk(MediaService::DISK)->imageSize(48)
                    ->getStateUsing(fn (Product $p) => $p->images->first()?->media?->path)
                    ->extraImgAttributes(['style' => 'object-fit:cover;border-radius:.375rem', 'loading' => 'lazy', 'alt' => '']),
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
                TextColumn::make('stock')->label('Stock')->badge()
                    ->getStateUsing(fn (Product $p) => match (true) {
                        $p->variants_count === 0 => 'No variants',
                        $p->out_of_stock_count === 0 => 'In stock',
                        $p->out_of_stock_count === $p->variants_count => 'Out of stock',
                        default => $p->out_of_stock_count.' of '.$p->variants_count.' out',
                    })
                    ->color(fn (Product $p) => match (true) {
                        $p->out_of_stock_count === 0 && $p->variants_count > 0 => 'success',
                        $p->out_of_stock_count === $p->variants_count => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('primaryCategory.path')->label('Category')->toggleable(),
                TextColumn::make('brand.name')->label('Brand')->toggleable(isToggledHiddenByDefault: true),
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
                SelectFilter::make('brand_id')->label('Brand')->relationship('brand', 'name')->searchable()->preload(),
                TernaryFilter::make('is_featured')->label('Featured'),
                Filter::make('out_of_stock')->label('Has out-of-stock variants')
                    ->query(fn (Builder $query) => $query->whereHas('variants',
                        fn (Builder $query) => $query->where('stock_status', StockStatus::OutOfStock->value))),
            ])
            ->recordActions([EditAction::make()])
            ->toolbarActions([
                BulkActionGroup::make([
                    self::bulkStatus('bulk_publish', ProductStatus::Active, 'Publish', 'published', 'heroicon-o-globe-alt'),
                    self::bulkStatus('bulk_draft', ProductStatus::Draft, 'Set to draft', 'set to draft', 'heroicon-o-eye-slash'),
                ])->visible(fn () => auth()->user()?->can(Permission::CatalogManage->value) ?? false),
            ])
            ->paginated([25, 50, 100]);
    }

    /** Each product goes through ProductService (rules, audit log); failures are listed, the rest still change. */
    private static function bulkStatus(string $name, ProductStatus $status, string $label, string $done, string $icon): BulkAction
    {
        return BulkAction::make($name)->label($label)->icon($icon)->requiresConfirmation()
            ->action(function (Collection $records) use ($status, $done) {
                /** @var User $actor */
                $actor = auth()->user();
                $ok = 0;
                $skipped = [];
                foreach ($records as $product) {
                    try {
                        app(ProductService::class)->update($product, ['status' => $status->value], $actor);
                        $ok++;
                    } catch (ProductRuleViolation|AuthorizationException $e) {
                        $skipped[] = $product->name.': '.$e->getMessage();
                    }
                }
                $note = Notification::make()->title($ok.' '.($ok === 1 ? 'product' : 'products').' '.$done);
                $skipped === [] ? $note->success() : $note->warning()->persistent()
                    ->body(count($skipped).' skipped:<br>'.implode('<br>', array_map('e', array_slice($skipped, 0, 10))));
                $note->send();
            });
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
