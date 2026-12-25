<?php

namespace Tests\Feature\Reports;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Reports\SalesReport;
use App\Filament\Pages\Reports\SalesReportPage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Feature\Orders\OrderWorkflowTest;
use Tests\TestCase;

class SalesReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        config(['store.display_timezone' => 'Asia/Dhaka']);
        // 25 Dec 2026, 10:00 in Dhaka.
        $this->travelTo(Carbon::parse('2026-12-25 04:00:00', 'UTC'));
    }

    private function seedOrders(): void
    {
        // 24 Dec 23:30 Dhaka = 24 Dec 17:30 UTC; 25 Dec 00:30 Dhaka = 24 Dec 18:30 UTC (counts as the 25th).
        OrderWorkflowTest::makeOrder('delivered', ['placed_at' => Carbon::parse('2026-12-24 17:30', 'UTC'), 'payment_status' => 'paid']);
        OrderWorkflowTest::makeOrder('shipped', ['placed_at' => Carbon::parse('2026-12-24 18:30', 'UTC'), 'coupon_code' => 'WELCOME10', 'discount_amount' => 10000, 'grand_total_amount' => 101000]);
        OrderWorkflowTest::makeOrder('cancelled', ['placed_at' => Carbon::parse('2026-12-25 03:00', 'UTC')]);
        OrderWorkflowTest::makeOrder('pending', ['placed_at' => Carbon::parse('2026-11-30 10:00', 'UTC')]); // outside
    }

    public function test_totals_follow_bangladesh_days_and_exclude_cancelled(): void
    {
        $this->seedOrders();
        $report = SalesReport::forDates('2026-12-24', '2026-12-25');
        $s = $report->summary();

        $this->assertSame(2, $s['orders']);
        $this->assertSame(212000, $s['value']);
        $this->assertSame(106000, $s['average']);
        $this->assertSame(111000, $s['delivered_value']);
        $this->assertSame(111000, $s['collected']);
        $this->assertSame(101000, $s['cod_to_collect']);
        $this->assertSame(1, $s['cancelled_orders']);
        $this->assertSame(10000, $s['discount']);

        $this->assertSame([
            ['date' => '2026-12-24', 'orders' => 1, 'value' => 111000],
            ['date' => '2026-12-25', 'orders' => 1, 'value' => 101000],
        ], $report->daily());
        $this->assertSame([['name' => 'Baby Blanket', 'sku' => 'BB-1', 'quantity' => 4, 'value' => 200000, 'orders' => 2]], $report->topProducts());
        $this->assertSame([['district' => 'Dhaka', 'orders' => 2, 'value' => 212000]], $report->byDistrict());
        $this->assertSame([['code' => 'WELCOME10', 'orders' => 1, 'discount' => 10000, 'value' => 101000]], $report->coupons());
        $this->assertSame(['shipped', 'delivered', 'cancelled'], array_column($report->byStatus(), 'status'));

        $this->expectException(InvalidArgumentException::class);
        SalesReport::forDates('2026-12-25', '2026-12-01');
    }

    public function test_page_shows_figures_exports_csv_and_needs_reports_permission(): void
    {
        $this->seedOrders();
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($owner);

        $this->get(SalesReportPage::getUrl())->assertOk()->assertSee('Sales report')->assertSee('Baby Blanket');

        $page = Livewire::test(SalesReportPage::class)
            ->set('from', '2026-12-24')->set('to', '2026-12-25')
            ->assertSee('৳2,120')->assertSee('WELCOME10');

        $response = $page->instance()->exportCsv();
        $this->assertNotNull($response);
        ob_start();
        $response->sendContent();
        $csv = (string) ob_get_clean();
        $lines = array_values(array_filter(explode("\n", trim($csv))));
        $this->assertCount(4, $lines); // header + 3 orders placed in range (cancelled included, marked)
        $this->assertStringContainsString('Phone', $lines[0]);
        $this->assertStringContainsString('Cancelled', $csv);
        $this->assertStringContainsString('1010.00', $csv);

        Livewire::test(SalesReportPage::class)->set('from', '2026-12-25')->set('to', '2026-12-01')->assertHasErrors('range');

        $this->assertSame("'=SUM(A1)", SalesReportPage::safeCell('=SUM(A1)'));

        $support = User::factory()->staff(StaffRole::OrderSupport)->create();
        $support->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($support)->get(SalesReportPage::getUrl())->assertForbidden();
    }
}
