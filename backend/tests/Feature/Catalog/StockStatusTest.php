<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Catalog\Services\StockStatusService;
use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class StockStatusTest extends TestCase
{
    use RefreshDatabase;

    private StockStatusService $service;

    private User $owner;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(StockStatusService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
    }

    private function variant(string $code = 'RMP-1'): ProductVariant
    {
        $product = app(ProductService::class)->create([
            'type' => 'simple',
            'status' => 'active',
            'name' => 'Romper '.$code,
            'product_code' => $code,
            'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 120000],
        ], $this->owner);

        return $product->variants()->firstOrFail();
    }

    /** @return array<string, array{StaffRole, bool}> */
    public static function roles(): array
    {
        return [
            'owner' => [StaffRole::Owner, true],
            'manager' => [StaffRole::Manager, true],
            'order & support' => [StaffRole::OrderSupport, true],
            'content editor' => [StaffRole::ContentEditor, false],
        ];
    }

    #[DataProvider('roles')]
    public function test_only_permitted_roles_change_stock_status(StaffRole $role, bool $allowed): void
    {
        $variant = $this->variant();
        $actor = User::factory()->staff($role)->create();

        if (! $allowed) {
            $this->expectException(ProductRuleViolation::class);
        }

        $this->assertTrue($this->service->set($variant, StockStatus::OutOfStock, $actor));
        $this->assertSame(StockStatus::OutOfStock, $variant->fresh()->stock_status);
    }

    public function test_customers_and_inactive_staff_are_refused(): void
    {
        $variant = $this->variant();
        $inactive = User::factory()->staff(StaffRole::Owner)->create(['is_active' => false]);
        $customer = User::factory()->create();

        foreach ([$inactive, $customer] as $actor) {
            try {
                $this->service->set($variant, StockStatus::OutOfStock, $actor);
                $this->fail('Expected refusal.');
            } catch (ProductRuleViolation $e) {
                $this->assertSame('stock_status', $e->field);
            }
        }
        $this->assertSame(StockStatus::InStock, $variant->fresh()->stock_status);
    }

    public function test_every_change_is_logged_with_actor_and_old_and_new_value(): void
    {
        $variant = $this->variant();
        $support = User::factory()->staff(StaffRole::OrderSupport)->create();
        $before = Activity::query()->count();

        // No signed-in user: the causer must still be the acting staff member.
        $this->service->set($variant, StockStatus::OutOfStock, $support);

        $log = Activity::query()->where('log_name', 'catalog')->latest('id')->firstOrFail();
        $this->assertSame($before + 1, Activity::query()->count());
        $this->assertSame($support->id, $log->causer_id);
        $this->assertTrue($log->subject->is($variant));
        $this->assertSame('in_stock', $log->properties['old']['stock_status']);
        $this->assertSame('out_of_stock', $log->properties['attributes']['stock_status']);
    }

    public function test_setting_the_same_status_changes_and_logs_nothing(): void
    {
        $variant = $this->variant();
        $before = Activity::query()->count();

        $this->assertFalse($this->service->set($variant, StockStatus::InStock, $this->owner));
        $this->assertSame($before, Activity::query()->count());
    }

    public function test_bulk_reports_changed_unchanged_and_missing_variants(): void
    {
        $a = $this->variant('A-1');
        $b = $this->variant('B-1');
        $this->service->set($b, StockStatus::OutOfStock, $this->owner);

        $result = $this->service->bulkSet([$a->id, $b->id, 999999], StockStatus::OutOfStock, $this->owner);

        $this->assertSame([$a->sku], $result->changedSkus);
        $this->assertSame([$b->sku], $result->unchangedSkus);
        $this->assertSame([999999 => 'Variant not found.'], $result->failed);
        $this->assertSame('1 changed, 1 already set, 1 failed', $result->summary());
        $this->assertSame(StockStatus::OutOfStock, $a->fresh()->stock_status);
    }

    public function test_bulk_is_refused_without_permission_and_limits_the_selection(): void
    {
        $variant = $this->variant();
        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();

        try {
            $this->service->bulkSet([$variant->id], StockStatus::OutOfStock, $editor);
            $this->fail('Expected refusal.');
        } catch (ProductRuleViolation) {
        }
        $this->assertSame(StockStatus::InStock, $variant->fresh()->stock_status);

        $this->expectException(ProductRuleViolation::class);
        $this->service->bulkSet(range(1, StockStatusService::BULK_LIMIT + 1), StockStatus::OutOfStock, $this->owner);
    }

    public function test_out_of_stock_shows_in_the_api_and_leaves_the_in_stock_listing(): void
    {
        $variant = $this->variant();
        /** @var Product $product */
        $product = $variant->product;

        $this->service->set($variant, StockStatus::OutOfStock, $this->owner);

        $this->getJson('/api/v1/products/'.$product->slug)
            ->assertOk()
            ->assertJsonPath('data.availability', 'out_of_stock')
            ->assertJsonPath('data.variants.0.availability', 'out_of_stock');
        $this->getJson('/api/v1/products?in_stock=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/products')->assertOk()->assertJsonCount(1, 'data');
    }
}
