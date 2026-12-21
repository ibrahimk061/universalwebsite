<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class OrderAdminTest extends TestCase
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

    public function test_support_sees_orders_and_confirms_one(): void
    {
        $this->signIn(StaffRole::OrderSupport);
        $order = OrderWorkflowTest::makeOrder();

        $this->get(OrderResource::getUrl('index'))->assertOk()->assertSee($order->reference);
        $this->get(OrderResource::getUrl('view', ['record' => $order->reference]))->assertOk()
            ->assertSee('Baby Blanket')->assertSee('House 1, Road 2');

        Livewire::test(ListOrders::class)->assertCanSeeTableRecords([$order]);
        Livewire::test(ViewOrder::class, ['record' => $order->reference])
            ->assertActionVisible('confirm')
            ->assertActionHidden('deliver')
            ->callAction('confirm');
        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->status);

        // After confirmation Order & Support no longer sees Cancel (D-8).
        Livewire::test(ViewOrder::class, ['record' => $order->reference])->assertActionHidden('cancel');
    }

    public function test_list_has_stage_tabs_and_bulk_actions_skip_orders_that_cannot_move(): void
    {
        $manager = $this->signIn(StaffRole::Manager);
        $pending = OrderWorkflowTest::makeOrder();
        $confirmed = OrderWorkflowTest::makeOrder();
        app(OrderWorkflow::class)->transition($confirmed, OrderStatus::Confirmed, $manager);

        Livewire::test(ListOrders::class)
            ->set('activeTab', 'pending')->assertCanSeeTableRecords([$pending])->assertCanNotSeeTableRecords([$confirmed])
            ->set('activeTab', 'all')
            ->callTableBulkAction('bulk_process', [$pending, $confirmed])
            ->assertNotified('1 order processing');
        $this->assertSame(OrderStatus::Pending, $pending->fresh()->status);
        $this->assertSame(OrderStatus::Processing, $confirmed->fresh()->status);

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulk_cancel', [$pending, $confirmed], ['reason' => 'Customer asked'])
            ->assertNotified('2 orders cancelled');
        $this->assertSame(OrderStatus::Cancelled, $pending->fresh()->status);
    }

    public function test_order_support_cannot_bulk_cancel_confirmed_orders(): void
    {
        $support = $this->signIn(StaffRole::OrderSupport);
        $confirmed = OrderWorkflowTest::makeOrder();
        app(OrderWorkflow::class)->transition($confirmed, OrderStatus::Confirmed, $support);

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulk_cancel', [$confirmed], ['reason' => 'x'])
            ->assertNotified('0 orders cancelled');
        $this->assertSame(OrderStatus::Confirmed, $confirmed->fresh()->status);
    }

    public function test_manager_ships_with_tracking_number(): void
    {
        $this->signIn(StaffRole::Manager);
        $order = OrderWorkflowTest::makeOrder('packed');

        Livewire::test(ViewOrder::class, ['record' => $order->reference])
            ->callAction('ship', ['courier' => 'pathao', 'tracking_number' => 'PT-99']);
        $this->assertSame(OrderStatus::Shipped, $order->fresh()->status);
        $this->assertSame('PT-99', $order->shipments()->sole()->tracking_number);
        $this->get(OrderResource::getUrl('view', ['record' => $order->reference]))->assertOk()
            ->assertSee('Pathao · PT-99')->assertSee('packed → shipped');
    }

    public function test_invoice_and_slip_are_printable_by_staff_only(): void
    {
        $order = OrderWorkflowTest::makeOrder();
        $url = route('filament.admin.orders.invoice', ['order' => $order->reference]);

        $this->get($url)->assertRedirect();

        $this->signIn(StaffRole::OrderSupport);
        $this->get($url)->assertOk()->assertSee($order->reference)->assertSee('VAT')->assertSee('1,110')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get($url.'?type=slip')->assertOk()->assertSee('Cash to collect')->assertDontSee('Unit price');
    }

    public function test_content_editor_cannot_open_orders(): void
    {
        $this->signIn(StaffRole::ContentEditor);
        $order = OrderWorkflowTest::makeOrder();

        $this->get(OrderResource::getUrl('index'))->assertForbidden();
        $this->get(route('filament.admin.orders.invoice', ['order' => $order->reference]))->assertForbidden();
    }
}
