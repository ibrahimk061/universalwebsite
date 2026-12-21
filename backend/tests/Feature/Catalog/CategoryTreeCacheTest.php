<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Catalog\Services\CategoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CategoryTreeCacheTest extends TestCase
{
    use RefreshDatabase;

    /** Production stores serialize values and refuse objects (serializable_classes = false). */
    public function test_cached_tree_survives_a_serializing_cache_store(): void
    {
        Http::fake();
        config(['cache.default' => 'file', 'cache.stores.file.path' => storage_path('framework/cache/test-'.uniqid())]);
        Cache::flush();
        $baby = app(CategoryService::class)->create(['name' => 'Baby']);
        app(CategoryService::class)->create(['name' => 'Rompers', 'parent_id' => $baby->id]);
        CategoryTree::forget();

        app(CategoryTree::class)->visible(); // fills the cache
        $cached = app(CategoryTree::class)->visible(); // read back from the file store

        $this->assertInstanceOf(Category::class, $cached->get($baby->id));
        $this->assertSame('Baby', $cached->get($baby->id)->name);
        $this->assertCount(1, app(CategoryTree::class)->tree());
        $this->assertCount(1, app(CategoryTree::class)->tree()[0]['children']);
        Cache::flush();
    }
}
