<?php

namespace App\Filament\Resources\Orders\Widgets;

use App\Domain\Orders\Models\Order;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Support\Money\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** Order count and value per stage above the order list (FlowTech "Web orders" cards). */
class OrderStatusSummary extends StatsOverviewWidget
{
    /** Render with the page: on shared hosting a lazy widget is one more slow request (each showed "Loading…" for seconds). */
    protected static ?bool $isLazyLoaded = false;

    protected ?string $pollingInterval = null;

    protected function getColumns(): int
    {
        return 5;
    }

    protected function getStats(): array
    {
        $rows = Order::query()->toBase()->selectRaw('status, count(*) as orders, coalesce(sum(grand_total_amount), 0) as value')
            ->groupBy('status')->get()->keyBy('status');

        $stats = [];
        foreach (ListOrders::STAGES as $key => [$label, $statuses, $color]) {
            $orders = 0;
            $value = 0;
            foreach ($statuses as $status) {
                $orders += (int) ($rows[$status]->orders ?? 0);
                $value += (int) ($rows[$status]->value ?? 0);
            }
            $stats[] = Stat::make($label, Money::format($value))
                ->description($orders.' '.($orders === 1 ? 'order' : 'orders'))->color($color)
                ->url(ListOrders::getUrl(['tab' => $key]));
        }

        return $stats;
    }
}
