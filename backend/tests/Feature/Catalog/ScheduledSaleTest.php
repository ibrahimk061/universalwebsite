<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Scheduled sales (owner decision 2026-12-20): a sale price applies only
 * between its optional start and end; everything that prices goods follows it.
 */
class ScheduledSaleTest extends TestCase
{
    use RefreshDatabase;

    private ProductService $products;

    private User $owner;

    private int $categoryId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->products = app(ProductService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->categoryId = app(CategoryService::class)->create(['name' => 'Baby'])->id;
        Carbon::setTestNow('2026-12-20 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $variant */
    private function product(string $name, array $variant): Product
    {
        return $this->products->create([
            'type' => 'simple', 'name' => $name, 'product_code' => strtoupper(substr(md5($name), 0, 8)),
            'category_ids' => [$this->categoryId], 'status' => 'active',
            'variant' => $variant + ['regular_price' => 100000],
        ], $this->owner);
    }

    private function variant(Product $p): ProductVariant
    {
        return $p->variants()->firstOrFail();
    }

    public function test_price_follows_the_schedule(): void
    {
        $v = $this->variant($this->product('Romper', [
            'sale_price' => 80000, 'sale_starts_at' => '2026-12-21 00:00:00', 'sale_ends_at' => '2026-12-24 00:00:00',
        ]));

        $this->assertSame(100000, $v->currentPrice());
        $this->assertFalse($v->saleActive());
        $this->assertSame(80000, $v->currentPrice(Carbon::parse('2026-12-21 00:00:00')));
        $this->assertSame(80000, $v->currentPrice(Carbon::parse('2026-12-23 23:59:59')));
        $this->assertSame(100000, $v->currentPrice(Carbon::parse('2026-12-24 00:00:00')));

        // No dates: the sale is simply on, as before.
        $this->assertSame(80000, $this->variant($this->product('Bib', ['sale_price' => 80000]))->currentPrice());
        // Query scope agrees with the model.
        Carbon::setTestNow('2026-12-22 12:00:00');
        $this->assertSame(2, ProductVariant::whereSaleActive(ProductVariant::query())->count());
    }

    public function test_dates_are_validated_and_need_price_permission(): void
    {
        foreach ([
            [['sale_starts_at' => '2026-12-21 00:00'], 'sale_price'],
            [['sale_price' => 80000, 'sale_starts_at' => '2026-12-22 00:00', 'sale_ends_at' => '2026-12-21 00:00'], 'sale_ends_at'],
            [['sale_price' => 80000, 'sale_ends_at' => 'not a date'], 'sale_ends_at'],
        ] as $i => [$variant, $field]) {
            try {
                $this->product("Bad {$i}", $variant);
                $this->fail("Case {$i} should fail");
            } catch (ProductRuleViolation $e) {
                $this->assertSame($field, $e->field);
            }
        }

        // Sale dates change what customers pay, so they need the price permission.
        $v = $this->variant($this->product('Cap', ['sale_price' => 80000]));
        $catalogOnly = User::factory()->staff(StaffRole::OrderSupport)->create();
        $catalogOnly->givePermissionTo('catalog.manage');
        try {
            $this->products->updateVariant($v, ['sale_ends_at' => '2026-12-25 00:00'], $catalogOnly);
            $this->fail('Sale dates must need prices.manage');
        } catch (ProductRuleViolation $e) {
            $this->assertSame('sale_ends_at', $e->field);
        }
        $this->assertNull($v->fresh()->sale_ends_at);
    }

    public function test_api_shows_the_live_price_and_the_real_end_time(): void
    {
        $this->product('Romper', ['sale_price' => 80000, 'sale_ends_at' => '2026-12-24 18:00:00']);
        $this->product('Later Sale', ['sale_price' => 70000, 'sale_starts_at' => '2026-12-22 00:00:00']);

        $this->getJson('/api/v1/products/romper')->assertOk()
            ->assertJsonPath('data.variants.0.price.amount', 80000)
            ->assertJsonPath('data.variants.0.sale_ends_at', '2026-12-24T18:00:00Z');
        $this->getJson('/api/v1/products/later-sale')->assertOk()
            ->assertJsonPath('data.variants.0.price.amount', 100000)
            ->assertJsonPath('data.variants.0.sale_ends_at', null);

        $cards = collect($this->getJson('/api/v1/products?sort=price_asc')->assertOk()->json('data'))->keyBy('slug');
        $this->assertTrue($cards['romper']['price']['on_sale']);
        $this->assertSame('2026-12-24T18:00:00Z', $cards['romper']['price']['sale_ends_at']);
        $this->assertFalse($cards['later-sale']['price']['on_sale']);
        $this->assertSame(100000, $cards['later-sale']['price']['min']['amount']);
    }

    public function test_cart_prices_live_when_a_sale_ends(): void
    {
        $v = $this->variant($this->product('Romper', ['sale_price' => 80000, 'sale_ends_at' => '2026-12-20 12:00:00']));
        $add = $this->postJson('/api/v1/cart/items', ['variant_id' => $v->id, 'quantity' => 1])->assertCreated();
        $this->assertSame(80000, $add->json('data.totals.subtotal.amount'));

        Carbon::setTestNow('2026-12-20 12:00:01');
        $this->getJson('/api/v1/cart', ['X-Cart-Token' => $add->json('data.token')])->assertOk()
            ->assertJsonPath('data.totals.subtotal.amount', 100000);
    }

    public function test_scheduler_keeps_listing_prices_in_step_and_revalidates_the_storefront(): void
    {
        config(['store.revalidate_url' => 'https://shop.example/api/revalidate/', 'store.storefront_secret' => str_repeat('s', 40)]);
        Http::fake();
        $p = $this->product('Romper', ['sale_price' => 80000, 'sale_starts_at' => '2026-12-21 00:00:00', 'sale_ends_at' => '2026-12-22 00:00:00']);
        $this->product('Plain', []);
        $this->assertSame(100000, $p->fresh()->min_price);

        $this->assertSame(0, $this->products->refreshScheduledSalePrices());

        Carbon::setTestNow('2026-12-21 00:00:30');
        Artisan::call('schedule:run');
        $this->assertSame(80000, $p->fresh()->min_price);
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://shop.example/api/revalidate/' && $r['tags'] === ['products']);

        Carbon::setTestNow('2026-12-22 00:00:30');
        $this->assertSame(1, $this->products->refreshScheduledSalePrices());
        $this->assertSame(100000, $p->fresh()->min_price);
    }
}
