<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Catalog\Support\Specifications;
use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSpecificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_paste_parser_makes_sections_from_colons_tabs_and_dashes(): void
    {
        $groups = Specifications::parse("General\nMaterial: 100% cotton\nSize\t70 x 140 cm\n\nCare:\nWashing - Machine wash cold\nnot a spec line that is long enough to be ignored as a heading because it is very long indeed\n");

        $this->assertSame([
            ['title' => 'General', 'rows' => [['name' => 'Material', 'value' => '100% cotton'], ['name' => 'Size', 'value' => '70 x 140 cm']]],
            ['title' => 'Care', 'rows' => [['name' => 'Washing', 'value' => 'Machine wash cold']]],
        ], $groups);
        $this->assertSame([], Specifications::parse('   '));
    }

    public function test_service_cleans_saves_and_api_returns_sections(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $category = app(CategoryService::class)->create(['name' => 'Baby']);
        $service = app(ProductService::class);
        $product = $service->create([
            'type' => 'simple', 'name' => 'Bath Towel', 'product_code' => 'bt-1', 'status' => 'active',
            'category_ids' => [$category->id], 'variant' => ['regular_price' => 50000],
            'specification_groups' => [
                ['title' => ' <b>General</b> ', 'rows' => [['name' => 'Material', 'value' => 'Cotton <script>x</script>'], ['name' => '', 'value' => '']]],
                ['title' => 'Empty', 'rows' => [['name' => '', 'value' => '']]],
            ],
        ], $owner);

        // MySQL JSON may reorder object keys, so compare without key order.
        $this->assertEquals([['title' => 'General', 'rows' => [['name' => 'Material', 'value' => 'Cotton x']]]], $product->fresh()->specification_groups);
        $this->getJson('/api/v1/products/'.$product->slug)->assertOk()
            ->assertJsonPath('data.specification_groups.0.title', 'General')
            ->assertJsonPath('data.specification_groups.0.rows.0.value', 'Cotton x');

        try {
            $service->update($product, ['specification_groups' => [['title' => 'X', 'rows' => [['name' => 'Material', 'value' => '']]]]], $owner);
            $this->fail('half-filled row accepted');
        } catch (ProductRuleViolation $e) {
            $this->assertSame('specification_groups', $e->field);
        }

        $service->update($product, ['specification_groups' => []], $owner);
        $this->assertNull($product->fresh()->specification_groups);
    }
}
