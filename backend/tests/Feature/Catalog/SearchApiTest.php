<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchApiTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Category $toys;

    private Category $clothing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $categories = app(CategoryService::class);
        $baby = $categories->create(['name' => 'Baby']);
        $this->clothing = $categories->create(['name' => 'Clothing', 'parent_id' => $baby->id]);
        $this->toys = $categories->create(['name' => 'Soft Toys']);
    }

    /** @param array<string, mixed> $overrides */
    private function product(string $name, string $code, array $overrides = []): Product
    {
        return app(ProductService::class)->create(array_merge([
            'type' => 'simple',
            'name' => $name,
            'product_code' => $code,
            'category_ids' => [$this->clothing->id],
            'status' => 'active',
            'variant' => ['regular_price' => 50000],
        ], $overrides), $this->owner);
    }

    private function slugs(string $url): array
    {
        return collect($this->getJson($url)->assertOk()->json('data'))->pluck('slug')->all();
    }

    public function test_matches_name_sku_brand_and_category_with_every_word_required(): void
    {
        $brand = Brand::query()->create(['name' => 'Little Star', 'slug' => 'little-star']);
        $this->product('Cotton Romper', 'BB-ROM-01');
        $this->product('Organic Romper Pink', 'BB-ROM-02', ['brand_id' => $brand->id]);
        $this->product('Teddy Bear', 'TY-TED-01', ['category_ids' => [$this->toys->id]]);
        $this->product('Hidden Romper', 'BB-ROM-03', ['status' => 'draft']);

        $this->assertEqualsCanonicalizing(['cotton-romper', 'organic-romper-pink'], $this->slugs('/api/v1/search?q=romper'));
        $this->assertSame(['organic-romper-pink'], $this->slugs('/api/v1/search?q=ROMPER%20pink'));
        $this->assertSame(['teddy-bear'], $this->slugs('/api/v1/search?q=ty-ted'));
        $this->assertSame(['organic-romper-pink'], $this->slugs('/api/v1/search?q=little%20star'));
        $this->assertSame(['teddy-bear'], $this->slugs('/api/v1/search?q=soft%20toys'));
        // A parent category name also finds products in its sub-categories.
        $this->assertEqualsCanonicalizing(['cotton-romper', 'organic-romper-pink'], $this->slugs('/api/v1/search?q=baby'));
        $this->assertSame([], $this->slugs('/api/v1/search?q=romper%20teddy'));

        $this->getJson('/api/v1/search?q=romper')->assertJsonPath('meta.query', 'romper')->assertJsonPath('meta.total', 2);
    }

    public function test_relevance_puts_names_starting_with_the_query_first(): void
    {
        $this->product('Baby Romper Set', 'A1', ['variant' => ['regular_price' => 10000]]);
        $this->product('Romper Classic', 'A2', ['variant' => ['regular_price' => 30000]]);
        $this->product('Romper', 'A3', ['variant' => ['regular_price' => 20000]]);

        $this->assertSame(['romper', 'romper-classic', 'baby-romper-set'], $this->slugs('/api/v1/search?q=romper'));
        $this->assertSame(['baby-romper-set', 'romper', 'romper-classic'], $this->slugs('/api/v1/search?q=romper&sort=price_asc'));
    }

    public function test_like_wildcards_are_literal(): void
    {
        $this->product('Cotton Romper', 'C1');
        $this->product('100% Cotton Bib', 'C2');

        $this->assertSame([], $this->slugs('/api/v1/search?q=%25%25'));
        $this->assertSame(['100-cotton-bib'], $this->slugs('/api/v1/search?q=100%25'));
        $this->assertSame([], $this->slugs('/api/v1/search?q=__'));
    }

    public function test_in_stock_filter_and_validation(): void
    {
        $this->product('Romper One', 'R1');
        $this->product('Romper Two', 'R2', ['variant' => ['regular_price' => 50000, 'stock_status' => 'out_of_stock']]);

        $this->assertSame(['romper-one'], $this->slugs('/api/v1/search?q=romper&in_stock=1'));
        $this->getJson('/api/v1/search?q=r')->assertUnprocessable();
        $this->getJson('/api/v1/search')->assertUnprocessable();
        $this->getJson('/api/v1/search?q=romper&sort=best')->assertUnprocessable();
        $this->getJson('/api/v1/search?q='.str_repeat('a', 101))->assertUnprocessable();
    }

    public function test_suggest_lists_categories_then_products_up_to_eight(): void
    {
        foreach (range(1, 9) as $i) {
            $this->product("Soft Blanket {$i}", "SB{$i}");
        }

        $data = $this->getJson('/api/v1/search/suggest?q=soft')->assertOk()->json('data');
        $this->assertCount(8, $data);
        $this->assertSame(['type' => 'category', 'label' => 'Soft Toys', 'url' => '/soft-toys/'], $data[0]);
        $this->assertSame('product', $data[1]['type']);
        $this->assertStringStartsWith('/soft-blanket-', $data[1]['url']);

        $this->getJson('/api/v1/search/suggest?q=s')->assertUnprocessable();
    }

    public function test_search_is_rate_limited(): void
    {
        foreach (range(1, 30) as $i) {
            $this->getJson('/api/v1/search?q=romper')->assertOk();
        }
        $this->getJson('/api/v1/search?q=romper')->assertStatus(429);
    }
}
