<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Filament\Resources\Products\ProductResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/** Product list in the FlowTech layout: status tabs with counts above the table. */
class ListProducts extends ListRecords
{
    protected static string $resource = ProductResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Add product')];
    }

    public function getTabs(): array
    {
        $counts = Product::query()->toBase()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $tabs = ['all' => Tab::make('All')->badge((string) $counts->sum())];
        foreach (ProductStatus::cases() as $status) {
            $tabs[$status->value] = Tab::make($status->label())
                ->badge((string) ($counts[$status->value] ?? 0))
                ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status->value));
        }

        return $tabs;
    }
}
