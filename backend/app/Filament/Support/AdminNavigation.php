<?php

namespace App\Filament\Support;

use App\Filament\Pages\Appearance;
use App\Filament\Pages\BusinessSettingsPage;
use App\Filament\Pages\EmailMessagesPage;
use App\Filament\Pages\Reports\SalesReportPage;
use App\Filament\Pages\SmsMessagesPage;
use App\Filament\Resources;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Illuminate\Support\HtmlString;

/**
 * Sidebar in the FlowTech admin layout: one collapsible section per area,
 * each with an icon and its pages listed under it; only the section of the
 * current page starts open. Items show only to staff who may open them.
 */
final class AdminNavigation
{
    /** @return array<string, array{icon: string, items: list<class-string|NavigationItem>}> */
    private static function sections(): array
    {
        return [
            'Sales' => ['icon' => 'heroicon-o-shopping-bag', 'items' => [
                Resources\Orders\OrderResource::class,
                Resources\Returns\ReturnRequestResource::class,
                Resources\BlockedPhones\BlockedPhoneResource::class,
            ]],
            'Parties' => ['icon' => 'heroicon-o-user-group', 'items' => [
                Resources\Customers\CustomerResource::class,
            ]],
            'Products' => ['icon' => 'heroicon-o-cube', 'items' => [
                self::addProduct(),
                Resources\Products\ProductResource::class,
                Resources\Categories\CategoryResource::class,
                Resources\Brands\BrandResource::class,
                Resources\Attributes\AttributeResource::class,
                Resources\AttributeSets\AttributeSetResource::class,
                Resources\Stock\StockResource::class,
                Resources\Reviews\ReviewResource::class,
            ]],
            'Shipping' => ['icon' => 'heroicon-o-truck', 'items' => [
                Resources\ShippingZones\ShippingZoneResource::class,
                Resources\ShippingClasses\ShippingClassResource::class,
            ]],
            'Media' => ['icon' => 'heroicon-o-photo', 'items' => [
                Resources\Media\MediaResource::class,
            ]],
            'Marketing' => ['icon' => 'heroicon-o-megaphone', 'items' => [
                Resources\Coupons\CouponResource::class,
            ]],
            'CMS' => ['icon' => 'heroicon-o-document-text', 'items' => [
                Resources\BlogPosts\BlogPostResource::class,
                Resources\ContentPages\ContentPageResource::class,
            ]],
            'Appearance' => ['icon' => 'heroicon-o-paint-brush', 'items' => [
                Appearance\OverviewPage::class,
                Appearance\ThemesPage::class,
                Appearance\DesignPage::class,
                Appearance\CustomisePage::class,
                Appearance\MenusPage::class,
                Appearance\WidgetsPage::class,
                Appearance\SectionsPage::class,
                Appearance\BannersPage::class,
                Resources\AppearanceVersions\AppearanceVersionResource::class,
            ]],
            'Integrations' => ['icon' => 'heroicon-o-puzzle-piece', 'items' => [
                Resources\Integrations\PaymentIntegrationResource::class,
                Resources\Integrations\CourierIntegrationResource::class,
                Resources\Integrations\SmsIntegrationResource::class,
                SmsMessagesPage::class,
                Resources\Integrations\EmailIntegrationResource::class,
                EmailMessagesPage::class,
                Resources\Integrations\MessagingIntegrationResource::class,
                Resources\Integrations\MarketingIntegrationResource::class,
                Resources\IntegrationLogs\IntegrationLogResource::class,
            ]],
            'Reports' => ['icon' => 'heroicon-o-chart-bar', 'items' => [
                SalesReportPage::class,
            ]],
            'Users & Roles' => ['icon' => 'heroicon-o-users', 'items' => [
                Resources\Staff\StaffResource::class,
                Resources\ActivityLogs\ActivityLogResource::class,
            ]],
            'Settings' => ['icon' => 'heroicon-o-cog-6-tooth', 'items' => [
                BusinessSettingsPage::class,
                Resources\VatRates\VatRateResource::class,
            ]],
        ];
    }

    public static function build(NavigationBuilder $builder): NavigationBuilder
    {
        $builder->items(Dashboard::getNavigationItems());

        foreach (self::sections() as $label => $section) {
            $items = [];
            foreach ($section['items'] as $entry) {
                if ($entry instanceof NavigationItem) {
                    $items[] = $entry;

                    continue;
                }
                if (! $entry::shouldRegisterNavigation() || ! $entry::canAccess()) {
                    continue;
                }
                foreach ($entry::getNavigationItems() as $item) {
                    // A section has the icon; FlowTech lists the pages under it as plain links.
                    $items[] = $item->icon(null)->activeIcon(null)->group($label);
                }
            }

            $builder->group(
                NavigationGroup::make($label)->icon($section['icon'])->items($items)
                    ->collapsed(fn (): bool => ! collect($items)->contains(fn (NavigationItem $item) => $item->isActive()))
                    ->collapsible(),
            );
        }

        return $builder;
    }

    /** Lists every class the sidebar knows, so a test can catch a page left out. */
    public static function registeredClasses(): array
    {
        return collect(self::sections())->flatMap(fn (array $s) => $s['items'])
            ->filter(fn ($entry) => is_string($entry))->values()->all();
    }

    /**
     * Filament remembers collapsed sections per browser; like FlowTech, always
     * open the section that holds the page being viewed.
     */
    public static function openActiveSectionScript(): HtmlString
    {
        return new HtmlString(<<<'HTML'
            <script>
                (() => {
                    const open = () => {
                        const group = document.querySelector('.fi-sidebar-group:has(.fi-sidebar-item.fi-active)')
                        const store = window.Alpine?.store('sidebar')
                        if (group && store && store.groupIsCollapsed(group.dataset.groupLabel)) {
                            store.toggleCollapsedGroup(group.dataset.groupLabel)
                        }
                    }
                    document.addEventListener('alpine:initialized', open)
                    document.addEventListener('livewire:navigated', open)
                })()
            </script>
            HTML);
    }

    private static function addProduct(): NavigationItem
    {
        return NavigationItem::make('Add product')
            ->url(fn () => Resources\Products\ProductResource::getUrl('create'))
            ->isActiveWhen(fn () => request()->routeIs(Resources\Products\ProductResource::getRouteBaseName().'.create'))
            ->visible(fn () => Resources\Products\ProductResource::canCreate())
            ->sort(-1);
    }
}
