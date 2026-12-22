<?php

namespace Tests\Feature\Cart;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Services\CartQuoter;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Catalog\Services\StockStatusService;
use App\Domain\Customers\Services\CustomerAuthService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Settings\Services\BusinessSettings;
use App\Domain\Shipping\Services\ShippingService;
use App\Domain\Tax\Services\VatService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CartApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
    }

    private function variant(string $code, int $price, array $overrides = []): ProductVariant
    {
        return app(ProductService::class)->create(array_merge([
            'type' => 'simple', 'status' => 'active', 'name' => 'Item '.$code, 'product_code' => $code,
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => $price],
        ], $overrides), $this->owner)->variants()->firstOrFail();
    }

    /** Each request sends only the headers given (withHeaders() would persist). */
    private function req(string $method, string $uri, array $data = [], ?string $token = null, ?string $bearer = null): TestResponse
    {
        $headers = array_filter(['X-Cart-Token' => $token, 'Authorization' => $bearer ? 'Bearer '.$bearer : null]);
        $this->flushHeaders();
        app('auth')->forgetGuards();

        return $this->json($method, $uri, $data, $headers);
    }

    private function reqT(?string $token, string $method, string $uri, array $data = []): TestResponse
    {
        return $this->req($method, $uri, $data, $token);
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    private function add(ProductVariant $variant, int $qty, ?string $token = null): array
    {
        $response = $this->req('POST', '/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => $qty], $token);
        $response->assertCreated();

        return [$token ?? $response->json('data.token'), $response->json('data')];
    }

    public function test_guest_cart_is_created_on_first_add_and_token_is_hashed(): void
    {
        $variant = $this->variant('A-1', 50000);
        [$token, $data] = $this->add($variant, 2);

        $this->assertIsString($token);
        $this->assertSame(48, strlen($token));
        $this->assertSame(hash('sha256', $token), Cart::query()->value('token_hash'));
        $this->assertSame(100000, $data['totals']['subtotal']['amount']);
        $this->assertTrue($data['valid_for_checkout']);

        // Adding again sums the line; the token is not repeated.
        [, $again] = $this->add($variant, 1, $token);
        $this->assertNull($again['token']);
        $this->assertSame(3, $again['items'][0]['quantity']);

        $this->req('GET', '/api/v1/cart')->assertOk()->assertJsonPath('data.items', []);
        $this->reqT('wrong', 'GET', '/api/v1/cart')->assertOk()->assertJsonPath('data.items', []);
        $this->reqT($token, 'GET', '/api/v1/cart')->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_quantity_limit_comes_from_business_settings(): void
    {
        $variant = $this->variant('A-1', 50000);
        [$token] = $this->add($variant, 5);

        $this->reqT($token, 'POST', '/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['quantity']]]);

        app(BusinessSettings::class)->save([BusinessSettings::MAX_QTY_PER_LINE => 10], $this->owner);
        $item = Cart::query()->firstOrFail()->items()->firstOrFail();
        $this->reqT($token, 'PATCH', '/api/v1/cart/items/'.$item->id, ['quantity' => 10])
            ->assertOk()->assertJsonPath('data.items.0.quantity', 10)->assertJsonPath('data.items.0.max_qty', 10);

        // Lowering the limit later blocks checkout until the customer reduces the line.
        app(BusinessSettings::class)->save([BusinessSettings::MAX_QTY_PER_LINE => 4], $this->owner);
        $this->reqT($token, 'GET', '/api/v1/cart')
            ->assertJsonPath('data.items.0.notices', ['quantity_over_limit'])
            ->assertJsonPath('data.valid_for_checkout', false);
    }

    public function test_unavailable_items_are_refused_and_flagged(): void
    {
        $variant = $this->variant('A-1', 50000);
        $draft = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Draft', 'product_code' => 'DR-1',
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => 1000],
        ], $this->owner)->variants()->firstOrFail();

        $this->req('POST', '/api/v1/cart/items', ['variant_id' => $draft->id, 'quantity' => 1])
            ->assertStatus(409)->assertJsonPath('error.code', 'item_unavailable');
        $this->req('POST', '/api/v1/cart/items', ['variant_id' => 999999, 'quantity' => 1])
            ->assertStatus(409)->assertJsonPath('error.code', 'item_unavailable');

        [$token] = $this->add($variant, 1);
        app(StockStatusService::class)->set($variant, StockStatus::OutOfStock, $this->owner);

        $this->reqT($token, 'GET', '/api/v1/cart')->assertOk()
            ->assertJsonPath('data.items.0.availability', 'unavailable')
            ->assertJsonPath('data.items.0.notices', ['unavailable'])
            ->assertJsonPath('data.totals.subtotal.amount', 0)
            ->assertJsonPath('data.valid_for_checkout', false);
        $this->reqT($token, 'POST', '/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1])
            ->assertStatus(409);
    }

    public function test_price_change_notice_and_client_prices_ignored(): void
    {
        $variant = $this->variant('A-1', 50000);
        $this->req('POST', '/api/v1/cart/items', ['variant_id' => $variant->id, 'quantity' => 1, 'price' => 1, 'unit_price' => 1])
            ->assertCreated()->assertJsonPath('data.totals.total.amount', 50000);
        $token = null;
        $cart = Cart::query()->firstOrFail();
        app(ProductService::class)->updateVariant($variant, ['regular_price' => 60000], $this->owner);

        $line = $cart->items()->firstOrFail();
        $this->assertSame(50000, $line->added_unit_price);
        $quote = app(CartQuoter::class)->quote($cart);
        $this->assertSame(['price_changed'], $quote->lines[0]->notices);
        $this->assertSame(60000, $quote->subtotal);
        $this->assertNull($token);
    }

    public function test_vat_and_delivery_in_the_quote(): void
    {
        app(VatService::class)->save(null, ['name' => 'Standard', 'rate' => '15', 'is_default' => true], $this->owner);
        $zero = app(VatService::class)->save(null, ['name' => 'Exempt', 'rate' => '0'], $this->owner);
        $a = $this->variant('A-1', 100000);
        $b = $this->variant('B-1', 33333, ['vat_rate_id' => $zero->id]);
        $zone = app(ShippingService::class)->saveZone(null, ['name' => 'Dhaka', 'regions' => [['district' => 'Dhaka']]], $this->owner);
        $home = app(ShippingService::class)->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'Home', 'cost' => 6000], $this->owner);

        [$token] = $this->add($a, 1);
        $this->add($b, 3, $token);

        $this->reqT($token, 'POST', '/api/v1/cart/validate', ['district' => 'dhaka', 'police_station' => 'Gulshan', 'shipping_method_id' => $home->id])
            ->assertOk()
            ->assertJsonPath('data.totals.subtotal.amount', 199999)
            ->assertJsonPath('data.totals.vat.amount', 15000)
            ->assertJsonPath('data.totals.shipping.amount', 6000)
            ->assertJsonPath('data.totals.total.amount', 220999)
            ->assertJsonPath('data.items.0.vat_rate', '15')
            ->assertJsonPath('data.items.1.vat_rate', '0')
            ->assertJsonPath('data.shipping_options.0.selected', true);

        $this->reqT($token, 'POST', '/api/v1/cart/validate', ['district' => 'Feni', 'shipping_method_id' => $home->id])
            ->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['shipping_method_id']]]);
        $this->reqT($token, 'POST', '/api/v1/cart/validate', ['district' => 'Atlantis'])
            ->assertStatus(422);
    }

    public function test_items_of_another_cart_cannot_be_touched(): void
    {
        $variant = $this->variant('A-1', 50000);
        [$tokenA] = $this->add($variant, 1);
        [$tokenB] = $this->add($variant, 1);
        $itemA = Cart::query()->where('token_hash', hash('sha256', $tokenA))->firstOrFail()->items()->firstOrFail();

        $this->reqT($tokenB, 'PATCH', '/api/v1/cart/items/'.$itemA->id, ['quantity' => 2])->assertNotFound();
        $this->reqT($tokenB, 'DELETE', '/api/v1/cart/items/'.$itemA->id)->assertNotFound();
        $this->req('PATCH', '/api/v1/cart/items/'.$itemA->id, ['quantity' => 2])->assertNotFound();
        $this->assertSame(1, $itemA->fresh()->quantity);

        $this->reqT($tokenA, 'DELETE', '/api/v1/cart/items/'.$itemA->id)
            ->assertOk()->assertJsonPath('data.items', []);
    }

    public function test_guest_cart_merges_into_customer_cart_on_sign_in(): void
    {
        $a = $this->variant('A-1', 50000);
        $b = $this->variant('B-1', 20000);
        $customer = User::factory()->create();
        $bearer = $customer->createToken('t', [CustomerAuthService::TOKEN_ABILITY])->plainTextToken;

        $this->req('POST', '/api/v1/cart/items', ['variant_id' => $a->id, 'quantity' => 4], null, $bearer)->assertCreated()
            ->assertJsonPath('data.token', null);
        [$guestToken] = $this->add($a, 3);
        $this->add($b, 1, $guestToken);

        $this->req('GET', '/api/v1/cart', [], $guestToken, $bearer)->assertOk()
            ->assertJsonPath('data.items.0.quantity', 5) // 4 + 3 capped at 5
            ->assertJsonPath('data.items.1.quantity', 1);
        $this->assertSame(1, Cart::query()->count());

        $staff = User::factory()->staff(StaffRole::Manager)->create();
        $staffToken = $staff->createToken('t', [CustomerAuthService::TOKEN_ABILITY])->plainTextToken;
        $this->req('GET', '/api/v1/cart', [], null, $staffToken)->assertUnauthorized();
    }

    public function test_cart_suggests_cross_sells_not_already_in_the_cart(): void
    {
        $romper = $this->variant('R-1', 100000);
        $bib = $this->variant('B-1', 20000);
        $cap = $this->variant('C-1', 30000);
        app(ProductService::class)->update($romper->product, ['links' => ['cross_sell' => [$bib->product_id, $cap->product_id]]], $this->owner);

        [$token, $data] = $this->add($romper, 1);
        $this->assertSame(['Item B-1', 'Item C-1'], array_column($data['cross_sells'], 'name'));

        [, $data] = $this->add($bib, 1, $token);
        $this->assertSame(['Item C-1'], array_column($data['cross_sells'], 'name'));
    }
}
