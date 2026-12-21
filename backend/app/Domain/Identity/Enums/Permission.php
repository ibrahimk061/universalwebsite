<?php

namespace App\Domain\Identity\Enums;

/**
 * Granular admin permissions (docs/ARCHITECTURE.md §8). Roles are only
 * bundles of these, so roles can be split later without code changes.
 */
enum Permission: string
{
    case CatalogView = 'catalog.view';
    case CatalogManage = 'catalog.manage';
    case PricesManage = 'prices.manage';
    case PricesViewCost = 'prices.view_cost';
    case StockStatusManage = 'stock_status.manage';
    case OrdersView = 'orders.view';
    case OrdersManage = 'orders.manage';
    case OrdersCancelAfterConfirm = 'orders.cancel_after_confirm';
    case OrdersRefund = 'orders.refund';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case ContentManage = 'content.manage';
    case ReviewsManage = 'reviews.manage';
    case AppearanceManage = 'appearance.manage';
    case AppearancePublish = 'appearance.publish';
    case AppearanceCode = 'appearance.code';
    case ShippingManage = 'shipping.manage';
    case ReportsView = 'reports.view';
    case SettingsManage = 'settings.manage';
    case StaffManage = 'staff.manage';
    case ActivityLogView = 'activity_log.view';
    /** Marker: holders must use two-factor login in the admin panel. */
    case RequireTwoFactor = 'admin.require_two_factor';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $p) => $p->value, self::cases());
    }
}
