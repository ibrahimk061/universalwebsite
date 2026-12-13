<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\StaffRole;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(count(Permission::cases()), PermissionModel::count());
        $this->assertSame(count(StaffRole::cases()), Role::count());
    }

    public function test_role_matrix_matches_the_architecture_doc(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $has = fn (StaffRole $role, Permission $p): bool => Role::findByName($role->value)->hasPermissionTo($p->value);

        // Owner: everything.
        foreach (Permission::cases() as $p) {
            $this->assertTrue($has(StaffRole::Owner, $p), "owner should have {$p->value}");
        }

        // Manager: no staff, settings, tracking code or cost prices; must use 2FA.
        $this->assertTrue($has(StaffRole::Manager, Permission::OrdersRefund));
        $this->assertTrue($has(StaffRole::Manager, Permission::RequireTwoFactor));
        $this->assertFalse($has(StaffRole::Manager, Permission::StaffManage));
        $this->assertFalse($has(StaffRole::Manager, Permission::SettingsManage));
        $this->assertFalse($has(StaffRole::Manager, Permission::AppearanceCode));
        $this->assertFalse($has(StaffRole::Manager, Permission::PricesViewCost));

        // Order & Support: orders and customers, no refunds, no 2FA requirement.
        $this->assertTrue($has(StaffRole::OrderSupport, Permission::OrdersManage));
        $this->assertTrue($has(StaffRole::OrderSupport, Permission::StockStatusManage));
        $this->assertFalse($has(StaffRole::OrderSupport, Permission::OrdersRefund));
        $this->assertFalse($has(StaffRole::OrderSupport, Permission::CatalogManage));
        $this->assertFalse($has(StaffRole::OrderSupport, Permission::RequireTwoFactor));

        // Content Editor: content and appearance only, cannot publish a theme.
        $this->assertTrue($has(StaffRole::ContentEditor, Permission::ContentManage));
        $this->assertTrue($has(StaffRole::ContentEditor, Permission::AppearanceManage));
        $this->assertFalse($has(StaffRole::ContentEditor, Permission::AppearancePublish));
        $this->assertFalse($has(StaffRole::ContentEditor, Permission::OrdersView));
    }
}
