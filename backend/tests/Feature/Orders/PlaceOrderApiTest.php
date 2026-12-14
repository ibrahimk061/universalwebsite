<?php

namespace Tests\Feature\Orders;

use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Catalog\Services\StockStatusService;
use App\Domain\Customers\Services\CustomerAuthService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\BlockedPhone;
use App\Domain\Orders\Models\IdempotencyKey;
use App\Domain\Orders\Models\Order;
use App\Domain\Settings\Services\BusinessSettings;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\Services\ShippingService;
use App\Domain\Tax\Services\VatService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PlaceOrderApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $category;

    private ShippingMethod $home;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
        app(VatService::class)->save(null, ['name' => 'Standard', 'rate' => '5', 'is_default' => true], $this->owner);
        $zone = app(ShippingService::class)->saveZone(null, ['name' => 'Dhaka', 'regions' => [['district' => 'Dhaka']]], $this->owner);
        $this->home = app(ShippingService::class)->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'Home delivery', 'cost' => 6000], $this->owner);
    }

    private function variant(string $code, int $price): ProductVariant
    {
        return app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => 'Item '.$code, 'product_code' => $code,
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => $price],
        ], $this->owner)->variants()->firstOrFail();
    }

    /** @param  array<string, string|null>  $headers */
    private function req(string $method, string $uri, array $data = [], array $headers = []): TestResponse
    {
        $this->flushHeaders();
        app('auth')->forgetGuards();

        return $this->json($method, $uri, $data, array_filter($headers));
    }

    private function cartWith(ProductVariant $variant, int $qty = 2, ?string $bearer = null): ?string
    {
        $response = $this->req('POST', '/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => $qty],
            ['Authorization' => $bearer ? 'Bearer '.$bearer : null]);
        $response->assertCreated();

        return $response->json('data.token');
    }

    /** @return array<string, mixed> */
    private function payload(int $expectedTotal, array $overrides = []): array
    {
        return array_replace_recursive([
            'customer' => ['name' => 'Rahima Akter', 'phone' => '01712 345678', 'email' => null],
            'address' => ['district' => 'Dhaka', 'police_station' => 'Gulshan', 'address_line' => 'House 1, Road 2', 'landmark' => null],
            'shipping_method_id' => $this->home->id,
            'payment_method' => 'cod',
            'customer_note' => 'Call before delivery',
            'expected_total' => $expectedTotal,
        ], $overrides);
    }

    private function place(?string $cartToken, array $payload, ?string $key = null, ?string $bearer = null): TestResponse
    {
        return $this->req('POST', '/api/v1/orders', $payload, [
            'X-Cart-Token' => $cartToken,
            'Idempotency-Key' => $key ?? (string) Str::uuid(),
            'Authorization' => $bearer ? 'Bearer '.$bearer : null,
        ]);
    }

    public function test_guest_places_cod_order_with_server_totals_and_snapshots(): void
    {
        $variant = $this->variant('A-1', 50000); // ৳500
        $token = $this->cartWith($variant, 2);
        // 2 × 50000 = 100000, VAT 5% = 5000, delivery 6000 → 111000
        $response = $this->place($token, $this->payload(111000, ['unit_price' => 1, 'grand_total' => 1]));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.totals.subtotal.amount', 100000)
            ->assertJsonPath('data.totals.vat.amount', 5000)
            ->assertJsonPath('data.totals.shipping.amount', 6000)
            ->assertJsonPath('data.totals.total.amount', 111000)
            ->assertJsonPath('data.customer.phone', '+8801712345678')
            ->assertJsonPath('data.tracking.purchase_sent', false);
        $this->assertMatchesRegularExpression('/^ORD-[A-Z2-9]{6}$/', $response->json('data.reference'));

        $order = Order::query()->with(['items', 'address', 'statusHistory'])->sole();
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(hash('sha256', $response->json('data.access_token')), $order->access_token_hash);
        $this->assertSame('Home delivery', $order->shipping_method_title);
        $this->assertSame('Dhaka', $order->shipping_zone_name);
        $item = $order->items->sole();
        $this->assertSame(['A-1', 'Item A-1', 50000, 2, 500, 5000, 100000], [
            $item->sku, $item->product_name, $item->unit_price_amount, $item->quantity, $item->vat_rate_bp, $item->vat_amount, $item->line_total_amount,
        ]);
        $this->assertSame('Gulshan', $order->address->police_station);
        $this->assertSame('pending', $order->statusHistory->sole()->to);

        // Cart is emptied; stock status is untouched (D-1/D-2).
        $this->req('GET', '/api/v1/cart', [], ['X-Cart-Token' => $token])->assertJsonCount(0, 'data.items');
        $this->assertSame(StockStatus::InStock, $variant->fresh()->stock_status);
    }

    public function test_snapshot_does_not_change_when_the_product_changes_later(): void
    {
        $variant = $this->variant('A-2', 30000);
        $token = $this->cartWith($variant, 1);
        $this->place($token, $this->payload(30000 + 1500 + 6000))->assertCreated();

        app(ProductService::class)->updateVariant($variant, ['regular_price' => 99900], $this->owner);
        $variant->product->forceFill(['name' => 'Renamed'])->save();

        $item = Order::query()->sole()->items()->sole();
        $this->assertSame([30000, 'Item A-2'], [$item->unit_price_amount, $item->product_name]);
    }

    public function test_price_change_returns_409_with_new_totals_and_keeps_cart(): void
    {
        $variant = $this->variant('A-3', 50000);
        $token = $this->cartWith($variant, 1);

        $this->place($token, $this->payload(1000))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'price_changed')
            ->assertJsonPath('error.details.totals.total.amount', 50000 + 2500 + 6000);
        $this->assertSame(0, Order::query()->count());
        $this->req('GET', '/api/v1/cart', [], ['X-Cart-Token' => $token])->assertJsonCount(1, 'data.items');
    }

    public function test_out_of_stock_item_blocks_the_order(): void
    {
        $variant = $this->variant('A-4', 50000);
        $token = $this->cartWith($variant, 1);
        app(StockStatusService::class)->set($variant, StockStatus::OutOfStock, $this->owner);

        $this->place($token, $this->payload(58500))
            ->assertStatus(409)->assertJsonPath('error.code', 'item_unavailable')
            ->assertJsonPath('error.details.variant_ids.0', $variant->id);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_delivery_option_must_cover_the_address(): void
    {
        $token = $this->cartWith($this->variant('A-5', 50000), 1);

        $this->place($token, $this->payload(58500, ['address' => ['district' => 'Feni', 'police_station' => 'Feni Sadar']]))
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['shipping_method_id']]]);
    }

    public function test_validation_rejects_bad_phone_area_and_payment_method(): void
    {
        $token = $this->cartWith($this->variant('A-6', 50000), 1);

        $this->place($token, $this->payload(58500, ['customer' => ['phone' => '12345']]))
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['customer.phone']]]);
        $this->place($token, $this->payload(58500, ['address' => ['police_station' => 'Nowhere']]))
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['address.police_station']]]);
        $this->place($token, $this->payload(58500, ['payment_method' => 'bkash']))
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['payment_method']]]);
        $this->place($token, $this->payload(58500), '')->assertStatus(400)->assertJsonPath('error.code', 'idempotency_key_required');
    }

    public function test_idempotency_replays_same_request_and_rejects_a_different_one(): void
    {
        $token = $this->cartWith($this->variant('A-7', 50000), 1);
        $first = $this->place($token, $this->payload(58500), 'key-1')->assertCreated();

        $replay = $this->place($token, $this->payload(58500), 'key-1')->assertCreated();
        $this->assertSame($first->json('data.reference'), $replay->json('data.reference'));
        $this->assertSame(1, Order::query()->count());

        $this->place($token, $this->payload(58500, ['customer_note' => 'other']), 'key-1')
            ->assertStatus(409)->assertJsonPath('error.code', 'idempotency_conflict');

        // The stored response is encrypted at rest (it holds the access token).
        $raw = IdempotencyKey::query()->sole()->getRawOriginal('response_body');
        $this->assertStringNotContainsString($first->json('data.access_token'), (string) $raw);
    }

    public function test_failed_attempt_releases_the_idempotency_key(): void
    {
        $token = $this->cartWith($this->variant('A-8', 50000), 1);
        $this->place($token, $this->payload(1), 'key-2')->assertStatus(409);
        $this->place($token, $this->payload(58500), 'key-2')->assertCreated();
    }

    public function test_empty_or_missing_cart_cannot_be_ordered(): void
    {
        $this->place(null, $this->payload(0))->assertStatus(409)->assertJsonPath('error.code', 'cart_empty');
    }

    public function test_blocked_phone_is_refused(): void
    {
        BlockedPhone::query()->create(['phone' => '+8801712345678', 'reason' => 'Fake orders']);
        $token = $this->cartWith($this->variant('A-9', 50000), 1);

        $this->place($token, $this->payload(58500))->assertStatus(403)->assertJsonPath('error.code', 'phone_blocked');
        $this->assertSame(0, Order::query()->count());
    }

    public function test_open_cod_orders_per_phone_are_limited(): void
    {
        app(BusinessSettings::class)->save([BusinessSettings::MAX_OPEN_COD_ORDERS_PER_PHONE => 1], $this->owner);
        $variant = $this->variant('B-1', 50000);

        $this->place($this->cartWith($variant, 1), $this->payload(58500))->assertCreated();
        $this->place($this->cartWith($variant, 1), $this->payload(58500, ['customer' => ['phone' => '+8801712345678']]))
            ->assertStatus(409)->assertJsonPath('error.code', 'too_many_open_orders')->assertJsonPath('error.details.limit', 1);

        // Once the open order is closed, the phone can order again.
        Order::query()->update(['status' => 'delivered']);
        $this->place($this->cartWith($variant, 1), $this->payload(58500))->assertCreated();
    }

    public function test_guest_lookup_needs_the_access_token(): void
    {
        $token = $this->cartWith($this->variant('B-2', 50000), 1);
        $placed = $this->place($token, $this->payload(58500))->assertCreated();
        $ref = $placed->json('data.reference');
        $access = $placed->json('data.access_token');
        $this->assertSame('/order/'.$ref.'?t='.$access, $placed->json('data.tracking_url'));

        $this->req('GET', "/api/v1/orders/{$ref}")->assertNotFound();
        $this->req('GET', "/api/v1/orders/{$ref}?t=wrong")->assertNotFound();
        $this->req('GET', '/api/v1/orders/ORD-ZZZZZZ?t='.$access)->assertNotFound();

        $this->req('GET', "/api/v1/orders/{$ref}?t={$access}")->assertOk()
            ->assertJsonPath('data.customer.phone', '017******78')
            ->assertJsonPath('data.address.address_line', null)
            ->assertJsonPath('data.timeline.0.status', 'pending')
            ->assertJsonMissingPath('data.access_token');

        $this->req('POST', "/api/v1/orders/{$ref}/tracking/purchase-sent?t={$access}")->assertOk();
        $this->req('POST', "/api/v1/orders/{$ref}/tracking/purchase-sent?t={$access}")->assertOk();
        $this->req('GET', "/api/v1/orders/{$ref}?t={$access}")->assertJsonPath('data.tracking.purchase_sent', true);
    }

    public function test_signed_in_customer_order_is_linked_and_readable_without_token(): void
    {
        $customer = User::factory()->create();
        $bearer = $customer->createToken('web', [CustomerAuthService::TOKEN_ABILITY])->plainTextToken;
        $other = User::factory()->create();
        $otherBearer = $other->createToken('web', [CustomerAuthService::TOKEN_ABILITY])->plainTextToken;

        $this->cartWith($this->variant('B-3', 50000), 1, $bearer);
        $ref = $this->place(null, $this->payload(58500), null, $bearer)->assertCreated()->json('data.reference');

        $this->assertSame($customer->id, Order::query()->sole()->user_id);
        $this->req('GET', "/api/v1/orders/{$ref}", [], ['Authorization' => 'Bearer '.$bearer])->assertOk();
        $this->req('GET', "/api/v1/orders/{$ref}", [], ['Authorization' => 'Bearer '.$otherBearer])->assertNotFound();
    }

    public function test_my_orders_lists_only_own_orders_newest_first(): void
    {
        $customer = User::factory()->create();
        $bearer = $customer->createToken('web', [CustomerAuthService::TOKEN_ABILITY])->plainTextToken;
        $other = User::factory()->create();
        $otherBearer = $other->createToken('web', [CustomerAuthService::TOKEN_ABILITY])->plainTextToken;

        $this->cartWith($this->variant('M-1', 50000), 1, $bearer);
        $first = $this->place(null, $this->payload(58500), null, $bearer)->assertCreated()->json('data.reference');
        $this->travel(1)->minutes();
        $this->cartWith($this->variant('M-2', 50000), 2, $bearer);
        $second = $this->place(null, $this->payload(111000), null, $bearer)->assertCreated()->json('data.reference');
        $this->cartWith($this->variant('M-3', 50000), 1);
        $guestToken = $this->cartWith($this->variant('M-4', 50000), 1);
        $this->place($guestToken, $this->payload(58500))->assertCreated();

        $this->req('GET', '/api/v1/me/orders', [], ['Authorization' => 'Bearer '.$bearer])->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.reference', $second)
            ->assertJsonPath('data.0.item_count', 1)
            ->assertJsonPath('data.0.total.amount', 111000)
            ->assertJsonPath('data.0.can_cancel', true)
            ->assertJsonPath('data.1.reference', $first)
            ->assertJsonPath('meta.total', 2);
        $this->req('GET', '/api/v1/me/orders', [], ['Authorization' => 'Bearer '.$otherBearer])->assertOk()->assertJsonCount(0, 'data');
        $this->req('GET', '/api/v1/me/orders')->assertUnauthorized();
    }
}
