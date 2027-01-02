<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Appearance\SectionsPage;
use App\Filament\Resources\Coupons\CouponResource;
use App\Filament\Resources\Media\MediaResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Returns\ReturnRequestResource;
use App\Filament\Resources\Stock\StockResource;
use Filament\Widgets\Widget;

/** Tile shortcuts at the top of the dashboard (FlowTech "Quick access"). Each tile shows only to staff who may open it. */
class QuickActions extends Widget
{
    /** Render with the page: on shared hosting a lazy widget is one more slow request (each showed "Loading…" for seconds). */
    protected static ?bool $isLazyLoaded = false;

    protected string $view = 'filament.widgets.quick-actions';

    protected static ?int $sort = -10;

    protected int|string|array $columnSpan = 'full';

    /** @return list<array{label: string, url: string, icon: string, tone: string}> */
    public function tiles(): array
    {
        $tiles = [
            ['New product', ProductResource::class, 'create', 'heroicon-o-plus-circle', '#f59e0b', fn () => ProductResource::canCreate()],
            ['Orders', OrderResource::class, 'index', 'heroicon-o-shopping-bag', '#10b981', fn () => OrderResource::canViewAny()],
            ['Products', ProductResource::class, 'index', 'heroicon-o-cube', '#6366f1', fn () => ProductResource::canViewAny()],
            ['Stock status', StockResource::class, 'index', 'heroicon-o-archive-box', '#0ea5e9', fn () => StockResource::canViewAny()],
            ['Returns', ReturnRequestResource::class, 'index', 'heroicon-o-arrow-uturn-left', '#ef4444', fn () => ReturnRequestResource::canViewAny()],
            ['Coupons', CouponResource::class, 'index', 'heroicon-o-ticket', '#ec4899', fn () => CouponResource::canViewAny()],
            ['Media library', MediaResource::class, 'index', 'heroicon-o-photo', '#8b5cf6', fn () => MediaResource::canViewAny()],
            ['Homepage sections', SectionsPage::class, null, 'heroicon-o-squares-2x2', '#14b8a6', fn () => SectionsPage::canAccess()],
        ];

        $out = [];
        foreach ($tiles as [$label, $class, $page, $icon, $tone, $allowed]) {
            if (! $allowed()) {
                continue;
            }
            $out[] = ['label' => $label, 'url' => $page === null ? $class::getUrl() : $class::getUrl($page), 'icon' => $icon, 'tone' => $tone];
        }

        return $out;
    }
}
