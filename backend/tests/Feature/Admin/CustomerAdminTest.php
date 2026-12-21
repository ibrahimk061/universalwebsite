<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class CustomerAdminTest extends TestCase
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

    public function test_support_sees_customers_with_order_count_and_value_but_not_staff(): void
    {
        $staff = $this->signIn(StaffRole::OrderSupport);
        $customer = User::factory()->customer()->create(['name' => 'Rahima Akter']);
        $order = OrderWorkflowTest::makeOrder('pending', ['user_id' => $customer->id]);
        OrderWorkflowTest::makeOrder('cancelled', ['user_id' => $customer->id]);

        Livewire::test(ListCustomers::class)
            ->assertCanSeeTableRecords([$customer])->assertCanNotSeeTableRecords([$staff])
            ->assertSee('৳1,110');

        $this->get(CustomerResource::getUrl('view', ['record' => $customer]))->assertOk()
            ->assertSee('Rahima Akter')->assertSee($order->reference);
        $this->get(CustomerResource::getUrl('view', ['record' => $staff]))->assertNotFound();
    }

    public function test_content_editor_cannot_open_customers(): void
    {
        $this->signIn(StaffRole::ContentEditor);

        $this->get(CustomerResource::getUrl('index'))->assertForbidden();
    }
}
