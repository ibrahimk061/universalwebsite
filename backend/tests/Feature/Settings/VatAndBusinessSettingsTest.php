<?php

namespace Tests\Feature\Settings;

use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Settings\Exceptions\SettingsRuleViolation;
use App\Domain\Settings\Services\BusinessSettings;
use App\Domain\Tax\Exceptions\VatRuleViolation;
use App\Domain\Tax\Models\VatRate;
use App\Domain\Tax\Services\VatService;
use App\Filament\Pages\BusinessSettingsPage;
use App\Filament\Resources\VatRates\Pages\ManageVatRates;
use App\Filament\Resources\VatRates\VatRateResource;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class VatAndBusinessSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private VatService $vat;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->vat = app(VatService::class);
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    private function product(array $overrides = [], ?User $actor = null): Product
    {
        return app(ProductService::class)->create(array_merge([
            'type' => 'simple', 'status' => 'active', 'name' => 'Romper', 'product_code' => 'RMP-1',
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => 100000],
        ], $overrides), $actor ?? $this->owner);
    }

    public function test_percent_parsing_and_rounding_have_no_floats(): void
    {
        $this->assertSame(1500, VatService::parsePercent('15'));
        $this->assertSame(750, VatService::parsePercent('7.5'));
        $this->assertSame(1, VatService::parsePercent('0.01'));
        $this->assertSame(0, VatService::parsePercent('0'));
        foreach (['-5', '15%', '101', 'abc', '1.234'] as $bad) {
            try {
                VatService::parsePercent($bad);
                $this->fail("Accepted {$bad}");
            } catch (VatRuleViolation) {
            }
        }

        $this->assertSame(15000, VatService::vatOn(100000, 1500)); // ৳1000 × 15% = ৳150
        $this->assertSame(1, VatService::vatOn(10, 750));          // 0.75 paisa rounds up
        $this->assertSame(0, VatService::vatOn(6, 750));           // 0.45 rounds down
        $this->assertSame(0, VatService::vatOn(99999, 0));
    }

    public function test_one_default_rate_and_owner_only(): void
    {
        $standard = $this->vat->save(null, ['name' => 'Standard', 'rate' => '15', 'is_default' => true], $this->owner);
        $reduced = $this->vat->save(null, ['name' => 'Reduced', 'rate' => '5'], $this->owner);

        $this->vat->save($reduced, ['is_default' => true], $this->owner);
        $this->assertFalse($standard->fresh()->is_default);
        $this->assertTrue($reduced->fresh()->is_default);

        foreach ([
            'is_default' => fn () => $this->vat->save($reduced->fresh(), ['is_default' => false], $this->owner),
            'is_active' => fn () => $this->vat->save($reduced->fresh(), ['is_active' => false], $this->owner),
            'permission' => fn () => $this->vat->save(null, ['name' => 'X', 'rate' => '10'], User::factory()->staff(StaffRole::Manager)->create()),
        ] as $field => $fn) {
            try {
                $fn();
                $this->fail("Expected {$field} violation");
            } catch (VatRuleViolation $e) {
                $this->assertSame($field, $e->field);
            }
        }

        $this->assertTrue(Activity::query()->where('log_name', 'tax')->where('subject_id', $reduced->id)->exists());
    }

    public function test_product_rate_falls_back_to_default_and_needs_price_permission(): void
    {
        $standard = $this->vat->save(null, ['name' => 'Standard', 'rate' => '15', 'is_default' => true], $this->owner);
        $zero = $this->vat->save(null, ['name' => 'Exempt', 'rate' => '0'], $this->owner);

        $product = $this->product();
        $this->assertTrue($this->vat->rateFor($product)->is($standard));

        app(ProductService::class)->update($product, ['vat_rate_id' => $zero->id], $this->owner);
        $this->assertTrue($this->vat->rateFor($product->fresh())->is($zero));

        // Content editors and order staff cannot change what customers pay.
        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();
        $editor->givePermissionTo('catalog.manage');
        try {
            app(ProductService::class)->update($product->fresh(), ['vat_rate_id' => null], $editor);
            $this->fail('Expected refusal');
        } catch (ProductRuleViolation $e) {
            $this->assertSame('vat_rate_id', $e->field);
        }

        $this->getJson('/api/v1/products/'.$product->slug)->assertOk()
            ->assertJsonPath('data.vat.rate', '0')
            ->assertJsonPath('data.vat.included_in_price', false)
            ->assertJsonPath('data.variants.0.max_qty', 5);

        try {
            $this->vat->delete($zero, $this->owner);
            $this->fail('Rate in use must not be deleted');
        } catch (VatRuleViolation $e) {
            $this->assertSame('products', $e->field);
        }
    }

    public function test_business_settings_defaults_validation_and_audit(): void
    {
        $settings = app(BusinessSettings::class);
        $this->assertSame(5, $settings->maxQtyPerLine());
        $this->assertSame(3, $settings->maxOpenCodOrdersPerPhone());

        $settings->save([BusinessSettings::MAX_QTY_PER_LINE => '10'], $this->owner);
        $this->assertSame(10, app(BusinessSettings::class)->maxQtyPerLine());
        $log = Activity::query()->where('log_name', 'settings')->latest('id')->firstOrFail();
        $this->assertSame($this->owner->id, $log->causer_id);

        foreach ([[BusinessSettings::MAX_QTY_PER_LINE => 0], [BusinessSettings::MAX_QTY_PER_LINE => 'lots'], [BusinessSettings::MAX_OPEN_COD_ORDERS_PER_PHONE => 51]] as $bad) {
            try {
                $settings->save($bad, $this->owner);
                $this->fail('Accepted '.json_encode($bad));
            } catch (SettingsRuleViolation) {
            }
        }

        $this->expectException(SettingsRuleViolation::class);
        $settings->save([BusinessSettings::MAX_QTY_PER_LINE => 3], User::factory()->staff(StaffRole::Manager)->create());
    }

    public function test_admin_pages(): void
    {
        $this->signIn(StaffRole::Manager);
        $this->get(BusinessSettingsPage::getUrl())->assertForbidden();
        $this->get(VatRateResource::getUrl('index'))->assertForbidden();

        $this->signIn(StaffRole::Owner);
        $this->get(BusinessSettingsPage::getUrl())->assertOk()->assertSee('Max quantity per item');

        Livewire::test(BusinessSettingsPage::class)
            ->assertSet('data.max_qty_per_line', 5)
            ->set('data.max_qty_per_line', 8)
            ->set('data.max_open_cod_orders_per_phone', 2)
            ->call('save')
            ->assertHasNoErrors()
            ->assertNotified('Business settings saved');
        $this->assertSame(8, app(BusinessSettings::class)->maxQtyPerLine());
        $this->assertSame(2, app(BusinessSettings::class)->maxOpenCodOrdersPerPhone());

        Livewire::test(ManageVatRates::class)
            ->callAction('create', ['name' => 'Standard VAT', 'rate' => '7.5', 'is_default' => true, 'is_active' => true, 'sort_order' => 0])
            ->assertHasNoFormErrors();
        $rate = VatRate::query()->firstOrFail();
        $this->assertSame(750, $rate->rate_bp);
        $this->assertTrue($rate->is_default);
    }
}
