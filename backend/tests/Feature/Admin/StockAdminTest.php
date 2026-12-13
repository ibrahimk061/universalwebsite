<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Stock\Pages\ListStock;
use App\Filament\Resources\Stock\StockResource;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class StockAdminTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    private function variant(string $code): ProductVariant
    {
        return app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Romper '.$code, 'product_code' => $code,
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => 120000],
        ], $this->owner)->variants()->firstOrFail();
    }

    public function test_order_support_opens_the_stock_page_but_content_editor_cannot(): void
    {
        $this->variant('A-1');

        $this->signIn(StaffRole::OrderSupport);
        $this->get(StockResource::getUrl('index'))->assertOk()->assertSee('A-1');

        $this->signIn(StaffRole::ContentEditor);
        $this->get(StockResource::getUrl('index'))->assertForbidden();
    }

    public function test_quick_toggle_flips_the_status_and_logs_the_actor(): void
    {
        $variant = $this->variant('A-1');
        $support = $this->signIn(StaffRole::OrderSupport);

        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('toggleStock')->table($variant))
            ->assertNotified();

        $this->assertSame(StockStatus::OutOfStock, $variant->fresh()->stock_status);
        $this->assertSame($support->id, Activity::query()->where('log_name', 'catalog')->latest('id')->value('causer_id'));

        Livewire::test(ListStock::class)
            ->callAction(TestAction::make('toggleStock')->table($variant));
        $this->assertSame(StockStatus::InStock, $variant->fresh()->stock_status);
    }

    public function test_bulk_action_marks_selected_variants_and_filter_finds_them(): void
    {
        $a = $this->variant('A-1');
        $b = $this->variant('B-1');
        $c = $this->variant('C-1');
        $this->signIn(StaffRole::Manager);

        Livewire::test(ListStock::class)
            ->selectTableRecords([$a->id, $b->id])
            ->callAction(TestAction::make('markOutOfStock')->table()->bulk())
            ->assertNotified('2 changed');

        $this->assertSame(StockStatus::OutOfStock, $a->fresh()->stock_status);
        $this->assertSame(StockStatus::OutOfStock, $b->fresh()->stock_status);
        $this->assertSame(StockStatus::InStock, $c->fresh()->stock_status);

        Livewire::test(ListStock::class)
            ->filterTable('stock_status', 'out_of_stock')
            ->assertCanSeeTableRecords([$a, $b])
            ->assertCanNotSeeTableRecords([$c]);

        Livewire::test(ListProducts::class)
            ->filterTable('out_of_stock')
            ->assertCanSeeTableRecords([$a->product, $b->product])
            ->assertCanNotSeeTableRecords([$c->product]);
    }
}
