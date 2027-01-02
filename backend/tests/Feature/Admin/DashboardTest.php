<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Widgets\LatestOrders;
use App\Filament\Widgets\OrdersChart;
use App\Filament\Widgets\QuickActions;
use App\Filament\Widgets\StoreOverview;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    public function test_owner_sees_quick_access_numbers_chart_and_latest_orders(): void
    {
        $this->signIn(StaffRole::Owner);

        // Widgets render with the page itself (not lazy): no "Loading…" round trips.
        $this->get(Dashboard::getUrl())->assertOk()->assertSee('Quick access')->assertSee('Orders today')->assertSee('No orders yet');
        Livewire::test(QuickActions::class)->assertSee('Quick access')->assertSee('New product')->assertSee('Homepage sections');
        Livewire::test(StoreOverview::class)->assertSee('Orders today')->assertSee('Order value this month');
        Livewire::test(OrdersChart::class)->assertOk();
        Livewire::test(LatestOrders::class)->assertSee('No orders yet');
    }

    public function test_content_editor_sees_no_order_or_money_figures(): void
    {
        $this->signIn(StaffRole::ContentEditor);

        $this->get(Dashboard::getUrl())->assertOk();
        Livewire::test(QuickActions::class)->assertDontSee('Orders')->assertSee('Media library');
        Livewire::test(StoreOverview::class)->assertDontSee('Orders today')->assertDontSee('Order value');
        $this->assertFalse(OrdersChart::canView());
        $this->assertFalse(LatestOrders::canView());
    }
}
