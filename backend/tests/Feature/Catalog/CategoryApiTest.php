<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryApiTest extends TestCase
{
    use RefreshDatabase;

    private CategoryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CategoryService::class);
        config(['store.storefront_url' => 'https://shop.example']);
    }

    public function test_tree_lists_visible_categories_nested_to_three_levels(): void
    {
        $baby = $this->service->create(['name' => 'Baby', 'sort_order' => 2]);
        $clothing = $this->service->create(['name' => 'Clothing', 'parent_id' => $baby->id]);
        $this->service->create(['name' => 'Rompers', 'parent_id' => $clothing->id]);
        $this->service->create(['name' => 'Mother', 'sort_order' => 1]);

        $this->getJson('/api/v1/categories')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'mother')
            ->assertJsonPath('data.1.slug', 'baby')
            ->assertJsonPath('data.1.children.0.path', 'baby/clothing')
            ->assertJsonPath('data.1.children.0.children.0.url', '/baby/clothing/rompers/');
    }

    public function test_children_of_a_hidden_category_are_hidden_too(): void
    {
        $baby = $this->service->create(['name' => 'Baby', 'is_active' => false]);
        $clothing = $this->service->create(['name' => 'Clothing', 'parent_id' => $baby->id]);

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/categories/baby/clothing')->assertNotFound();
        $this->getJson('/api/v1/resolve?path=/baby/clothing/')->assertNotFound();

        // Cache is cleared when the parent becomes visible.
        $this->service->update($baby, ['is_active' => true]);
        $this->getJson('/api/v1/categories/'.$clothing->path)->assertOk();
    }

    public function test_category_page_has_breadcrumb_seo_and_content_blocks(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $clothing = $this->service->create([
            'name' => 'Clothing',
            'parent_id' => $baby->id,
            'intro_html' => '<p>Soft clothes</p>',
            'show_price_table' => true,
        ]);
        $clothing->seo()->create(['meta_title' => 'Baby clothing in Bangladesh', 'robots' => 'noindex,follow']);
        $clothing->faqs()->create(['question' => 'Is it cotton?', 'answer_html' => '<p>Yes</p><script>x</script>', 'sort_order' => 1]);
        $clothing->faqs()->create(['question' => 'Hidden?', 'answer_html' => '<p>No</p>', 'is_active' => false]);

        $this->getJson('/api/v1/categories/baby/clothing')
            ->assertOk()
            ->assertJsonPath('data.breadcrumb', [
                ['name' => 'Baby', 'url' => '/baby/'],
                ['name' => 'Clothing', 'url' => '/baby/clothing/'],
            ])
            ->assertJsonPath('data.seo.title', 'Baby clothing in Bangladesh')
            ->assertJsonPath('data.seo.canonical', 'https://shop.example/baby/clothing/')
            ->assertJsonPath('data.seo.robots', 'noindex,follow')
            ->assertJsonPath('data.content.intro_html', '<p>Soft clothes</p>')
            ->assertJsonPath('data.content.bottom_html', null)
            ->assertJsonPath('data.content.price_table', [])
            ->assertJsonPath('data.content.faqs', [['question' => 'Is it cotton?', 'answer_html' => '<p>Yes</p>']])
            ->assertJsonPath('data.children', []);

        // Sub-categories are listed on the parent's page; hidden ones are left out.
        $this->service->create(['name' => 'Toys', 'parent_id' => $baby->id, 'is_active' => false]);
        $this->getJson('/api/v1/categories/baby')->assertOk()
            ->assertJsonCount(1, 'data.children')
            ->assertJsonPath('data.children.0.name', 'Clothing')
            ->assertJsonPath('data.children.0.url', '/baby/clothing/');
    }

    public function test_seo_falls_back_to_the_name_and_index_follow(): void
    {
        $this->service->create(['name' => 'Toys']);

        $this->getJson('/api/v1/categories/toys')
            ->assertOk()
            ->assertJsonPath('data.seo.title', 'Toys')
            ->assertJsonPath('data.seo.robots', 'index,follow')
            ->assertJsonPath('data.content.price_table', null)
            ->assertJsonPath('data.content.faqs', []);
    }

    public function test_resolve_returns_category_redirect_or_404(): void
    {
        $baby = $this->service->create(['name' => 'Baby']);
        $this->service->create(['name' => 'Clothing', 'parent_id' => $baby->id]);
        $this->service->update($baby, ['slug' => 'baby-care']);

        $this->getJson('/api/v1/resolve?path=/baby-care/clothing/')
            ->assertOk()
            ->assertJsonPath('data.type', 'category')
            ->assertJsonPath('data.path', 'baby-care/clothing');

        $this->getJson('/api/v1/resolve?path=/baby/clothing/')
            ->assertOk()
            ->assertJsonPath('data.type', 'redirect')
            ->assertJsonPath('data.redirect_to', '/baby-care/clothing/')
            ->assertJsonPath('data.status', 301);

        $this->getJson('/api/v1/resolve?path=/nothing-here/')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/v1/resolve?path=/a/b/c/d/')->assertNotFound();
        $this->getJson('/api/v1/resolve')->assertUnprocessable();
    }

    public function test_unknown_category_path_is_404(): void
    {
        Category::factory()->create(['slug' => 'baby', 'path' => 'baby']);

        $this->getJson('/api/v1/categories/baby/unknown')->assertNotFound();
    }
}
