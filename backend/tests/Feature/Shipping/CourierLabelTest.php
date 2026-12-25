<?php

namespace Tests\Feature\Shipping;

use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Models\User;
use App\Support\Barcode\Code128;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class CourierLabelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function staff(StaffRole $role = StaffRole::OrderSupport): User
    {
        return User::factory()->staff($role)->create();
    }

    public function test_code128_matches_the_reference_encoding(): void
    {
        // Every symbol is 11 modules wide and the stop symbol 13.
        $widths = Code128::widths('PJJ123C');
        $this->assertSame(11 * (1 + 7 + 1) + 13, array_sum($widths));
        $this->assertSame([2, 1, 1, 2, 1, 4], array_slice($widths, 0, 6)); // start B
        $this->assertSame([2, 3, 3, 1, 1, 1, 2], array_slice($widths, -7)); // stop
        // checksum: (104 + 48·1 + 42·2 + 42·3 + 17·4 + 18·5 + 19·6 + 35·7) mod 103 = 55 → pattern 311321
        $this->assertSame([3, 1, 1, 3, 2, 1], array_slice($widths, -13, 6));
        $this->assertStringContainsString('<svg', Code128::svg('ABC'));

        $this->expectException(InvalidArgumentException::class);
        Code128::widths("bad\x01");
    }

    public function test_labels_print_in_the_given_order_with_cod_and_consignment(): void
    {
        $unpaid = OrderWorkflowTest::makeOrder('shipped');
        $unpaid->shipments()->create(['courier' => 'steadfast', 'tracking_number' => 'TRK1', 'consignment_id' => '1424107', 'status' => 'shipped', 'shipped_at' => now()]);
        $paid = OrderWorkflowTest::makeOrder('packed', ['payment_status' => 'paid']);

        $html = $this->actingAs($this->staff())
            ->get(route('filament.admin.orders.labels', ['orders' => $paid->reference.','.$unpaid->reference, 'size' => 'a5']))
            ->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('A5 portrait', false)
            ->assertSee('1424107')->assertSee('TRK1')->assertSee('Steadfast')
            ->assertSee('House 1, Road 2')->assertSee('Gulshan, Dhaka')
            ->assertSee('Not booked with a courier yet')
            ->getContent();

        $this->assertLessThan(strpos($html, 'Label for '.$unpaid->reference), strpos($html, 'Label for '.$paid->reference));
        $this->assertMatchesRegularExpression('/>COD<.*?1,110/s', $html);
        $this->assertStringContainsString('>PAID<', $html);
    }

    public function test_labels_need_staff_and_valid_references(): void
    {
        $order = OrderWorkflowTest::makeOrder('packed');
        $url = route('filament.admin.orders.labels', ['orders' => $order->reference]);

        $this->get($url)->assertRedirect();
        $customer = User::factory()->create();
        $this->actingAs($customer)->get($url)->assertForbidden();

        $this->actingAs($this->staff())->get(route('filament.admin.orders.labels', ['orders' => '<script>']))->assertNotFound();
        $this->get(route('filament.admin.orders.labels', ['orders' => 'ORD-NOPE1']))->assertNotFound();
    }

    public function test_bulk_action_redirects_to_the_label_page(): void
    {
        $a = OrderWorkflowTest::makeOrder('packed');
        $b = OrderWorkflowTest::makeOrder('packed');
        $this->actingAs($this->staff());

        Livewire::test(ListOrders::class)
            ->callTableBulkAction('bulk_labels', [$a, $b])
            ->assertRedirectContains('/orders/labels/print?orders=');
    }
}
