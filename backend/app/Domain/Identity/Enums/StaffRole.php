<?php

namespace App\Domain\Identity\Enums;

/**
 * Phase 1 admin roles (D-10 default, owner may change).
 */
enum StaffRole: string
{
    case Owner = 'owner';
    case Manager = 'manager';
    case OrderSupport = 'order_support';
    case ContentEditor = 'content_editor';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner',
            self::Manager => 'Manager',
            self::OrderSupport => 'Order & Support',
            self::ContentEditor => 'Content Editor',
        };
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Manager => array_values(array_filter(
                Permission::cases(),
                fn (Permission $p) => ! in_array($p, [
                    Permission::PricesViewCost,
                    Permission::AppearanceCode,
                    Permission::SettingsManage,
                    Permission::StaffManage,
                ], true),
            )),
            self::OrderSupport => [
                Permission::CatalogView,
                Permission::StockStatusManage,
                Permission::OrdersView,
                Permission::OrdersManage,
                Permission::CustomersView,
                Permission::CustomersManage,
            ],
            self::ContentEditor => [
                Permission::CatalogView,
                Permission::ContentManage,
                Permission::ReviewsManage,
                Permission::AppearanceManage,
            ],
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
