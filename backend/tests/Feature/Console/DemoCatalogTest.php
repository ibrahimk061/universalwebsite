<?php

namespace Tests\Feature\Console;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DemoCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_needs_an_owner(): void
    {
        $this->artisan('store:demo-catalog')->assertFailed();
        $this->assertSame(0, Product::query()->count());
    }

    public function test_adds_categories_and_ten_published_products_once_and_can_archive_them(): void
    {
        User::factory()->staff(StaffRole::Owner)->create();

        $this->artisan('store:demo-catalog')->assertSuccessful();
        $this->assertSame(10, Product::query()->published()->where('product_code', 'like', 'DEMO-%')->count());
        $this->assertSame(6, Category::query()->count());
        $romper = Product::query()->where('product_code', 'DEMO-01')->sole();
        $this->assertSame(1, $romper->images()->count());
        $this->assertCount(2, $romper->linkedProducts(ProductLinkType::FrequentlyBoughtTogether)->get());
        $this->getJson('/api/v1/products/'.$romper->slug)->assertOk()->assertJsonCount(2, 'data.frequently_bought_together');

        // Second run adds nothing.
        $this->artisan('store:demo-catalog')->assertSuccessful();
        $this->assertSame(10, Product::query()->count());

        $this->artisan('store:demo-catalog --remove')->assertSuccessful();
        $this->assertSame(10, Product::query()->where('status', ProductStatus::Archived->value)->count());
        $this->assertSame(6, Category::query()->count());
    }

    public function test_adds_the_owners_50_product_list_next_to_the_first_demo_set(): void
    {
        User::factory()->staff(StaffRole::Owner)->create();
        $this->artisan('store:demo-catalog')->assertSuccessful();

        $this->artisan('store:demo-catalog --list=mishtuki-50')->assertSuccessful();
        $this->assertSame(60, Product::query()->published()->where('product_code', 'like', 'DEMO-%')->count());
        // 10 main categories (owner 2027-01-02: "add main category as 10"), plus the first set's 6.
        $this->assertSame(16, Category::query()->count());
        $this->assertSame(10 + 3, Category::query()->whereNull('parent_id')->count());

        $pump = Product::query()->where('product_code', 'DEMO-MC-033')->sole();
        $this->assertSame('Electric Breast Pump', $pump->name);
        $this->assertSame('Nursing & Breastfeeding', $pump->primaryCategory?->name);
        $this->assertNull($pump->primaryCategory?->parent_id);
        $this->assertSame(1, $pump->images()->count());
        $this->getJson('/api/v1/products/'.$pump->slug)->assertOk()
            ->assertJsonPath('data.variants.0.sku', 'DEMO-MC-033')
            ->assertJsonPath('data.variants.0.price.amount', 185000);

        // Running it again adds nothing; --remove hides both sets.
        $this->artisan('store:demo-catalog --list=mishtuki-50')->assertSuccessful();
        $this->assertSame(60, Product::query()->count());
        $this->artisan('store:demo-catalog --list=unknown')->assertFailed();
        $this->artisan('store:demo-catalog --remove')->assertSuccessful();
        $this->assertSame(60, Product::query()->where('status', ProductStatus::Archived->value)->count());
    }
}
