<?php

namespace App\Filament\Widgets;

use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Returns\Enums\ReturnStatus;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Reviews\Enums\ReviewStatus;
use App\Domain\Reviews\Models\ProductReview;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Returns\ReturnRequestResource;
use App\Filament\Resources\Reviews\ReviewResource;
use App\Filament\Resources\Stock\StockResource;
use App\Support\Money\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Carbon;

/**
 * Key numbers for the day (FlowTech "Business overview"). Order value counts
 * every order placed in the period except cancelled and failed ones; it is
 * not revenue or profit.
 */
class StoreOverview extends StatsOverviewWidget
{
    /** Render with the page: on shared hosting a lazy widget is one more slow request (each showed "Loading…" for seconds). */
    protected static ?bool $isLazyLoaded = false;

    protected static ?int $sort = -9;

    protected ?string $pollingInterval = '60s';

    protected function getColumns(): int
    {
        return 3;
    }

    public const EXCLUDED = [OrderStatus::Cancelled, OrderStatus::Failed];

    protected function getStats(): array
    {
        $user = auth()->user();
        $tz = (string) config('store.display_timezone');
        $todayStart = Carbon::now($tz)->startOfDay()->utc();
        $monthStart = Carbon::now($tz)->startOfMonth()->utc();
        $stats = [];

        if ($user?->can(Permission::OrdersView->value)) {
            $today = Order::query()->where('placed_at', '>=', $todayStart)->whereNotIn('status', self::EXCLUDED);
            $pending = Order::query()->where('status', OrderStatus::Pending)->count();
            $stats[] = Stat::make('Orders today', (string) (clone $today)->count())
                ->description('Excluding cancelled')->icon('heroicon-o-shopping-bag')->color('primary')
                ->url(OrderResource::getUrl('index'));
            $stats[] = Stat::make('Waiting for confirmation call', (string) $pending)
                ->description($pending > 0 ? 'Call and confirm these orders' : 'All caught up')
                ->icon('heroicon-o-phone')->color($pending > 0 ? 'warning' : 'success')
                ->url(OrderResource::getUrl('index', ['filters' => ['status' => ['values' => ['pending']]]]));

            if ($user->can(Permission::ReportsView->value)) {
                $month = Order::query()->where('placed_at', '>=', $monthStart)->whereNotIn('status', self::EXCLUDED);
                $count = (clone $month)->count();
                $value = (int) (clone $month)->sum('grand_total_amount');
                $stats[] = Stat::make('Order value this month', Money::format($value))
                    ->description($count.' orders · average '.Money::format($count > 0 ? intdiv($value, $count) : 0))
                    ->icon('heroicon-o-banknotes')->color('success');
            }
        }

        if (ReturnRequestResource::canViewAny()) {
            $returns = ReturnRequest::query()->where('status', ReturnStatus::Requested)->count();
            $stats[] = Stat::make('Return requests to review', (string) $returns)
                ->icon('heroicon-o-arrow-uturn-left')->color($returns > 0 ? 'danger' : 'gray')
                ->url(ReturnRequestResource::getUrl('index'));
        }

        if (ReviewResource::canViewAny()) {
            $reviews = ProductReview::query()->where('status', ReviewStatus::Pending)->count();
            $stats[] = Stat::make('Reviews to approve', (string) $reviews)
                ->icon('heroicon-o-star')->color($reviews > 0 ? 'warning' : 'gray')
                ->url(ReviewResource::getUrl('index'));
        }

        if (StockResource::canViewAny()) {
            $out = ProductVariant::query()->where('is_active', true)->where('stock_status', StockStatus::OutOfStock)->count();
            $stats[] = Stat::make('Out-of-stock variants', (string) $out)
                ->icon('heroicon-o-archive-box-x-mark')->color($out > 0 ? 'danger' : 'gray')
                ->url(StockResource::getUrl('index'));
        }

        return $stats;
    }
}
