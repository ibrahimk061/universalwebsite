<?php

namespace App\Filament\Widgets;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Models\Order;
use App\Support\Money\Money;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/** Daily order value for the last 30 days (Bangladesh dates), cancelled/failed excluded. */
class OrdersChart extends ChartWidget
{
    /** Render with the page: on shared hosting a lazy widget is one more slow request (each showed "Loading…" for seconds). */
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -8;

    protected ?string $heading = 'Order value, last 30 days';

    protected ?string $maxHeight = '260px';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can(Permission::ReportsView->value) ?? false;
    }

    protected function getType(): string
    {
        return 'bar';
    }

    protected function getData(): array
    {
        $tz = (string) config('store.display_timezone');
        $days = [];
        for ($i = 29; $i >= 0; $i--) {
            $days[Carbon::now($tz)->subDays($i)->format('Y-m-d')] = 0;
        }

        Order::query()
            ->where('placed_at', '>=', Carbon::now($tz)->subDays(29)->startOfDay()->utc())
            ->whereNotIn('status', StoreOverview::EXCLUDED)
            ->get(['placed_at', 'grand_total_amount'])
            ->each(function (Order $order) use (&$days, $tz) {
                $key = $order->placed_at->copy()->setTimezone($tz)->format('Y-m-d');
                if (isset($days[$key])) {
                    $days[$key] += $order->grand_total_amount;
                }
            });

        return [
            'datasets' => [[
                'label' => 'Order value (৳)',
                'data' => array_map(fn (int $paisa) => (float) Money::toDecimal($paisa), array_values($days)),
                'backgroundColor' => '#f59e0b',
                'borderRadius' => 4,
            ]],
            'labels' => array_map(fn (string $d) => Carbon::parse($d)->format('j M'), array_keys($days)),
        ];
    }
}
