<?php

namespace Tests\Feature\Promotions;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Exceptions\CouponRuleViolation;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Promotions\Services\CouponService;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\Services\ShippingService;
use App\Domain\Tax\Services\VatService;
use App\Filament\Resources\Coupons\Pages\ManageCoupons;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

class CouponTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $baby;

    private Category $clothing;

    private Category $toys;

    private ShippingMethod $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $categories = app(CategoryService::class);
        $this->baby = $categories->create(['name' => 'Baby']);
        $this->clothing = $categories->create(['name' => 'Clothing', 'parent_id' => $this->baby->id]);
        $this->toys = $categories->create(['name' => 'Toys']);
        app(VatService::class)->save(null, ['name' => 'Standard', 'rate' => '5', 'is_default' => true], $this->owner);
        $zone = app(ShippingService::class)->saveZone(null, ['name' => 'Dhaka', 'regions' => [['district' => 'Dhaka']]], $this->owner);
        $this->home = app(ShippingService::class)->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'Home delivery', 'cost' => 6000], $this->owner);
    }

    /** @param  array<string, mixed>  $variant */
    private function variant(string $code, Category $category, array $variant): ProductVariant
    {
        return app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => 'Item '.$code, 'product_code' => $code,
            'category_ids' => [$category->id], 'variant' => $variant,
        ], $this->owner)->variants()->firstOrFail();
    }

    /** @param  array<string, mixed>  $input */
    private function coupon(array $input): Coupon
    {
        return app(CouponService::class)->save($input + ['type' => 'percent', 'scope' => 'all', 'is_active' => true], null, $this->owner);
    }

    /** @param  array<string, string|null>  $headers */
    private function req(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        $this->flushHeaders();
        app('auth')->forgetGuards();

        return $this->json($method, $uri, $data, array_filter($headers));
    }

    /** @param  list<array{0: ProductVariant, 1: int}>  $lines */
    private function cart(array $lines): string
    {
        $token = null;
        foreach ($lines as [$variant, $qty]) {
            $r = $this->req('POST', '/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => $qty], ['X-Cart-Token' => $token])->assertCreated();
            $token ??= $r->json('data.token');
        }

        return (string) $token;
    }

    private function apply(string $token, string $code): TestResponse
    {
        return $this->req('POST', '/api/v1/cart/coupon', ['code' => $code], ['X-Cart-Token' => $token]);
    }

    private function place(string $token, int $expected, string $phone = '01712345678'): TestResponse
    {
        return $this->req('POST', '/api/v1/orders', [
            'customer' => ['name' => 'Rahima', 'phone' => $phone, 'email' => null],
            'address' => ['district' => 'Dhaka', 'police_station' => 'Gulshan', 'address_line' => 'House 1', 'landmark' => null],
            'shipping_method_id' => $this->home->id, 'payment_method' => 'cod', 'expected_total' => $expected,
        ], ['X-Cart-Token' => $token, 'Idempotency-Key' => (string) Str::uuid()]);
    }

    public function test_percent_coupon_with_cap_is_shared_over_lines_vat_after_discount_and_snapshotted(): void
    {
        $a = $this->variant('A', $this->clothing, ['regular_price' => 60000]); // ৳600
        $b = $this->variant('B', $this->toys, ['regular_price' => 40000]); // ৳400
        $this->coupon(['code' => 'eid10', 'percent' => 10, 'max_discount' => '80', 'min_order' => '500', 'description' => 'Eid offer']);
        $token = $this->cart([[$a, 1], [$b, 1]]);

        $this->apply($token, 'nope')->assertStatus(422)->assertJsonPath('error.fields.code.0', 'This coupon code is not valid.');

        // 10% of ৳1,000 = ৳100, capped at ৳80 → shared 60:40 = 4800 / 3200. VAT 5% after discount: 2760 + 1840.
        $this->apply($token, ' Eid10 ')->assertOk()
            ->assertJsonPath('data.coupon.code', 'EID10')
            ->assertJsonPath('data.coupon.applied', true)
            ->assertJsonPath('data.coupon.description', 'Eid offer')
            ->assertJsonPath('data.totals.discount.amount', 8000)
            ->assertJsonPath('data.items.0.discount.amount', 4800)
            ->assertJsonPath('data.items.1.discount.amount', 3200)
            ->assertJsonPath('data.totals.vat.amount', 4600)
            ->assertJsonPath('data.totals.total.amount', 100000 - 8000 + 4600);

        $total = 100000 - 8000 + 4600 + 6000;
        $this->place($token, $total)->assertCreated()
            ->assertJsonPath('data.coupon', 'EID10')
            ->assertJsonPath('data.totals.discount.amount', 8000)
            ->assertJsonPath('data.totals.total.amount', $total);

        $order = Order::query()->with('items')->sole();
        $this->assertSame([8000, 'EID10'], [$order->discount_amount, $order->coupon_code]);
        $this->assertSame([4800, 3200], $order->items->pluck('discount_amount')->all());
        $this->assertSame([2760, 1840], $order->items->pluck('vat_amount')->all());
        $this->assertSame(8000, CouponRedemption::query()->sole()->discount_amount);
        $this->req('GET', '/api/v1/cart', [], ['X-Cart-Token' => $token])->assertJsonPath('data.coupon', null);
    }

    public function test_scope_subcategories_and_sale_items(): void
    {
        $shirt = $this->variant('S', $this->clothing, ['regular_price' => 50000]);
        $onSale = $this->variant('P', $this->clothing, ['regular_price' => 50000, 'sale_price' => 40000]);
        $toy = $this->variant('T', $this->toys, ['regular_price' => 50000]);
        $coupon = $this->coupon(['code' => 'BABY', 'type' => 'fixed', 'amount' => '1000', 'scope' => 'categories', 'category_ids' => [$this->baby->id]]);

        // Toys are out of scope, sale items are left out: only the shirt (৳500) counts, so ৳1,000 off becomes ৳500.
        $token = $this->cart([[$shirt, 1], [$onSale, 1], [$toy, 1]]);
        $this->apply($token, 'BABY')->assertOk()
            ->assertJsonPath('data.totals.discount.amount', 50000)
            ->assertJsonPath('data.items.1.discount.amount', 0)
            ->assertJsonPath('data.items.2.discount.amount', 0);

        $only = $this->cart([[$onSale, 1]]);
        $this->apply($only, 'BABY')->assertStatus(422)->assertJsonPath('error.fields.code.0', 'This coupon can’t be used on items that are already on sale.');
        $this->apply($this->cart([[$toy, 1]]), 'BABY')->assertStatus(422)->assertJsonPath('error.fields.code.0', 'This coupon doesn’t apply to the items in your cart.');

        app(CouponService::class)->save(['code' => 'BABY', 'type' => 'fixed', 'amount' => '1000', 'scope' => 'categories', 'category_ids' => [$this->baby->id], 'applies_to_sale_items' => true, 'is_active' => true], $coupon, $this->owner);
        $this->apply($only, 'BABY')->assertOk()->assertJsonPath('data.totals.discount.amount', 40000);
    }

    public function test_limits_dates_minimum_and_free_delivery(): void
    {
        $item = $this->variant('L', $this->toys, ['regular_price' => 30000]);
        $this->coupon(['code' => 'SHIP', 'percent' => 0, 'free_shipping' => true, 'per_customer_limit' => 1, 'usage_limit' => 2]);
        $this->coupon(['code' => 'LATER', 'percent' => 5, 'starts_at' => now()->addDay()->toDateTimeString()]);
        $this->coupon(['code' => 'OLD', 'percent' => 5, 'starts_at' => now()->subDays(3)->toDateTimeString(), 'ends_at' => now()->subDay()->toDateTimeString()]);
        $this->coupon(['code' => 'BIG', 'percent' => 5, 'min_order' => '1000']);

        $token = $this->cart([[$item, 1]]);
        $this->apply($token, 'LATER')->assertStatus(422)->assertJsonPath('error.fields.code.0', 'This coupon is not active yet.');
        $this->apply($token, 'OLD')->assertStatus(422)->assertJsonPath('error.fields.code.0', 'This coupon has expired.');
        $this->apply($token, 'BIG')->assertStatus(422)->assertJsonPath('error.fields.code.0', 'Spend at least ৳1,000 (before VAT and delivery) to use this coupon.');

        // Free delivery: ৳300 + VAT ৳15 + delivery ৳0.
        $this->apply($token, 'SHIP')->assertOk()->assertJsonPath('data.coupon.free_shipping', true);
        $this->req('POST', '/api/v1/cart/validate', ['district' => 'Dhaka', 'shipping_method_id' => $this->home->id], ['X-Cart-Token' => $token])
            ->assertJsonPath('data.totals.shipping.amount', 0)->assertJsonPath('data.totals.total.amount', 31500);
        $this->place($token, 31500)->assertCreated()->assertJsonPath('data.totals.shipping.amount', 0);

        // Same phone again: per-customer limit (checked at checkout, where the phone is known).
        $again = $this->cart([[$item, 1]]);
        $this->apply($again, 'SHIP')->assertOk();
        $this->place($again, 31500)->assertStatus(409)->assertJsonPath('error.code', 'coupon_invalid')
            ->assertJsonPath('error.message', 'You have already used this coupon the maximum number of times.');

        // A cancelled order gives the use back.
        Order::query()->sole()->forceFill(['status' => OrderStatus::Cancelled])->save();
        $this->place($again, 31500)->assertCreated();

        // Total limit 2 (the cancelled order doesn't count): one more is fine, then it's used up.
        $third = $this->cart([[$item, 1]]);
        $this->apply($third, 'SHIP')->assertOk();
        $this->place($third, 31500, '01812345678')->assertCreated();
        $this->apply($this->cart([[$item, 1]]), 'SHIP')->assertStatus(422)->assertJsonPath('error.fields.code.0', 'This coupon has been fully used.');
    }

    public function test_coupon_that_stops_qualifying_is_shown_and_blocks_checkout(): void
    {
        $item = $this->variant('Q', $this->toys, ['regular_price' => 60000]);
        $this->coupon(['code' => 'MIN', 'percent' => 10, 'min_order' => '1000']);
        $token = $this->cart([[$item, 2]]);
        $this->apply($token, 'MIN')->assertOk()->assertJsonPath('data.totals.discount.amount', 12000);

        $id = $this->req('GET', '/api/v1/cart', [], ['X-Cart-Token' => $token])->json('data.items.0.id');
        $this->req('PATCH', "/api/v1/cart/items/{$id}", ['quantity' => 1], ['X-Cart-Token' => $token])->assertOk()
            ->assertJsonPath('data.coupon.applied', false)
            ->assertJsonPath('data.coupon.message', 'Spend at least ৳1,000 (before VAT and delivery) to use this coupon.')
            ->assertJsonPath('data.totals.discount.amount', 0);
        $this->place($token, 60000 + 3000 + 6000)->assertStatus(409)->assertJsonPath('error.code', 'coupon_invalid');

        $this->req('DELETE', '/api/v1/cart/coupon', [], ['X-Cart-Token' => $token])->assertOk()->assertJsonPath('data.coupon', null);
        $this->place($token, 60000 + 3000 + 6000)->assertCreated();
    }

    public function test_admin_rules_permissions_and_page(): void
    {
        $service = app(CouponService::class);
        foreach ([
            [['code' => 'a b'], 'code'],
            [['code' => 'OK1', 'percent' => 150], 'percent'],
            [['code' => 'OK1', 'percent' => 0], 'percent'],
            [['code' => 'OK1', 'percent' => 5, 'scope' => 'products', 'product_ids' => [999]], 'product_ids'],
            [['code' => 'OK1', 'percent' => 5, 'starts_at' => '2027-01-02 00:00', 'ends_at' => '2027-01-01 00:00'], 'ends_at'],
        ] as [$input, $field]) {
            try {
                $service->save($input + ['type' => 'percent', 'scope' => 'all'], null, $this->owner);
                $this->fail('Should refuse '.json_encode($input));
            } catch (CouponRuleViolation $e) {
                $this->assertSame($field, $e->field);
            }
        }
        $coupon = $this->coupon(['code' => 'SAVE5', 'percent' => 5]);
        try {
            $this->coupon(['code' => 'save5', 'percent' => 5]);
            $this->fail('Duplicate code');
        } catch (CouponRuleViolation $e) {
            $this->assertSame('code', $e->field);
        }

        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();
        $this->expectExceptionObject(new CouponRuleViolation('You don’t have permission to manage coupons.', 'permission'));
        try {
            $service->save(['code' => 'X1', 'type' => 'percent', 'percent' => 5], null, $editor);
        } finally {
            $manager = User::factory()->staff(StaffRole::Manager)->create();
            $manager->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
            $this->actingAs($manager);
            Livewire::test(ManageCoupons::class)->assertCanSeeTableRecords([$coupon])->assertSee('5% off');
            $this->assertDatabaseHas('activity_log', ['log_name' => 'promotions', 'subject_id' => $coupon->id, 'causer_id' => $this->owner->id]);
        }
    }
}
