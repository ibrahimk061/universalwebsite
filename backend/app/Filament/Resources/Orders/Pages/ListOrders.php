<?php

namespace App\Filament\Resources\Orders\Pages;

use App\Domain\Orders\Models\Order;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Widgets\OrderStatusSummary;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

/** Order list in the FlowTech layout: value cards, status tabs with counts, bulk actions. */
class ListOrders extends ListRecords
{
    protected static string $resource = OrderResource::class;

    /** Summary cards (key => [label, statuses, colour]). */
    public const STAGES = [
        'pending' => ['Pending', ['pending'], 'warning'],
        'in_progress' => ['In progress', ['confirmed', 'on_hold', 'processing', 'packed'], 'info'],
        'shipped' => ['Shipped', ['shipped'], 'primary'],
        'delivered' => ['Delivered', ['delivered'], 'success'],
        'cancelled' => ['Cancelled / returned', ['cancelled', 'failed', 'returned', 'refunded'], 'danger'],
    ];

    protected function getHeaderWidgets(): array
    {
        return [OrderStatusSummary::class];
    }

    public function getTabs(): array
    {
        $counts = Order::query()->toBase()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        $tabs = ['all' => Tab::make('All')->badge((string) $counts->sum())];
        foreach (self::STAGES as $key => [$label, $statuses, $color]) {
            $count = collect($statuses)->sum(fn (string $s) => (int) ($counts[$s] ?? 0));
            $tabs[$key] = Tab::make($label)
                ->badge((string) $count)->badgeColor($color)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('status', $statuses));
        }

        return $tabs;
    }
}
