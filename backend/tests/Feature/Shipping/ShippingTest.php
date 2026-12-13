<?php

namespace Tests\Feature\Shipping;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Shipping\Exceptions\ShippingRuleViolation;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Services\ShippingService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ShippingTest extends TestCase
{
    use RefreshDatabase;

    private ShippingService $service;

    private User $owner;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(ShippingService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
    }

    /** @param list<array{district: string, police_station?: string}> $regions */
    private function zone(string $name, array $regions, bool $catchAll = false): ShippingZone
    {
        return $this->service->saveZone(null, ['name' => $name, 'regions' => $regions, 'is_catch_all' => $catchAll], $this->owner);
    }

    private function product(string $code, int $price, ?int $classId = null): Product
    {
        return app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => 'Item '.$code, 'product_code' => $code,
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => $price],
            'shipping_class_id' => $classId,
        ], $this->owner);
    }

    private function assertViolation(string $field, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Expected a violation on {$field}.");
        } catch (ShippingRuleViolation $e) {
            $this->assertSame($field, $e->field, $e->getMessage());
        }
    }

    /** @param list<array{0: Product, 1: int}> $lines */
    private function estimate(string $district, ?string $station, array $lines): TestResponse
    {
        return $this->postJson('/api/v1/shipping/estimate', [
            'district' => $district,
            'police_station' => $station,
            'items' => array_map(fn (array $l) => ['variant_id' => $l[0]->variants()->value('id'), 'quantity' => $l[1]], $lines),
        ]);
    }

    public function test_only_shipping_managers_change_delivery_settings(): void
    {
        foreach ([StaffRole::OrderSupport, StaffRole::ContentEditor] as $role) {
            $actor = User::factory()->staff($role)->create();
            $this->assertViolation('permission', fn () => $this->service->saveZone(null, ['name' => 'X', 'regions' => [['district' => 'Dhaka']]], $actor));
        }

        $manager = User::factory()->staff(StaffRole::Manager)->create();
        $zone = $this->service->saveZone(null, ['name' => 'Inside Dhaka', 'regions' => [['district' => 'dhaka']]], $manager);
        $this->assertSame('Dhaka', $zone->regions()->value('district'));
    }

    public function test_zone_rules(): void
    {
        $this->zone('Inside Dhaka', [['district' => 'Dhaka']]);

        $this->assertViolation('regions', fn () => $this->zone('Nowhere', [['district' => 'Atlantis']]));
        $this->assertViolation('regions', fn () => $this->zone('Bad station', [['district' => 'Dhaka', 'police_station' => 'Teknaf']]));
        $this->assertViolation('regions', fn () => $this->zone('Again', [['district' => 'Dhaka']]));
        $this->assertViolation('regions', fn () => $this->zone('Twice', [['district' => 'Feni'], ['district' => 'feni']]));
        $this->assertViolation('regions', fn () => $this->zone('Empty', []));
        $this->assertViolation('name', fn () => $this->zone('  ', [['district' => 'Feni']]));

        // A police station may sit in a different zone than its district.
        $this->zone('Savar', [['district' => 'Dhaka', 'police_station' => 'savar']]);

        $this->zone('Everywhere else', [], catchAll: true);
        $this->assertViolation('is_catch_all', fn () => $this->zone('Second catch-all', [], catchAll: true));
        $this->assertViolation('regions', fn () => $this->service->saveZone(null, ['name' => 'Y', 'is_catch_all' => true, 'regions' => [['district' => 'Feni']]], $this->owner));
    }

    public function test_method_rules_and_audit(): void
    {
        $zone = $this->zone('Inside Dhaka', [['district' => 'Dhaka']]);

        $this->assertViolation('type', fn () => $this->service->saveMethod($zone, null, ['type' => 'teleport', 'title' => 'X'], $this->owner));
        $this->assertViolation('title', fn () => $this->service->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => ''], $this->owner));
        $this->assertViolation('cost', fn () => $this->service->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'X', 'cost' => -5], $this->owner));
        $this->assertViolation('cost', fn () => $this->service->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'X', 'cost' => 60.5], $this->owner));
        $this->assertViolation('class_costs', fn () => $this->service->saveMethod($zone, null, [
            'type' => 'flat_rate', 'title' => 'X', 'calculation' => 'class', 'class_costs' => [['shipping_class_id' => 999, 'cost' => 100]],
        ], $this->owner));

        $this->actingAs($this->owner);
        $method = $this->service->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'Home delivery', 'cost' => 6000], $this->owner);
        $this->service->saveMethod($zone, $method, ['cost' => 8000], $this->owner);

        $log = Activity::query()->where('log_name', 'shipping')->where('subject_id', $method->id)->latest('id')->firstOrFail();
        $this->assertSame(6000, $log->properties['old']['cost']);
        $this->assertSame(8000, $log->properties['attributes']['cost']);
        $this->assertSame($this->owner->id, $log->causer_id);

        // Free delivery and pickup never carry a cost.
        $free = $this->service->saveMethod($zone, null, ['type' => 'free_shipping', 'title' => 'Free', 'cost' => 5000, 'min_order_amount' => 300000], $this->owner);
        $this->assertSame(0, $free->cost);
        $this->assertSame(300000, $free->min_order_amount);
    }

    public function test_estimate_matches_police_station_then_district_then_everywhere_else(): void
    {
        $dhaka = $this->zone('Inside Dhaka', [['district' => 'Dhaka']]);
        $this->service->saveMethod($dhaka, null, ['type' => 'flat_rate', 'title' => 'Dhaka', 'cost' => 6000], $this->owner);
        $savar = $this->zone('Dhaka suburbs', [['district' => 'Dhaka', 'police_station' => 'Savar']]);
        $this->service->saveMethod($savar, null, ['type' => 'flat_rate', 'title' => 'Suburbs', 'cost' => 10000], $this->owner);
        $rest = $this->zone('Everywhere else', [], catchAll: true);
        $this->service->saveMethod($rest, null, ['type' => 'flat_rate', 'title' => 'Outside Dhaka', 'cost' => 12000], $this->owner);
        $item = $this->product('A-1', 50000);

        $this->estimate('dhaka', 'gulshan', [[$item, 1]])->assertOk()
            ->assertJsonPath('data.district', 'Dhaka')
            ->assertJsonPath('data.police_station', 'Gulshan')
            ->assertJsonPath('data.zone', 'Inside Dhaka')
            ->assertJsonPath('data.options.0.cost.amount', 6000);
        $this->estimate('Dhaka', 'Savar', [[$item, 1]])->assertOk()->assertJsonPath('data.options.0.cost.amount', 10000);
        $this->estimate('Feni', null, [[$item, 1]])->assertOk()->assertJsonPath('data.options.0.cost.amount', 12000);

        // Inactive zone is skipped.
        $savar->update(['is_active' => false]);
        $this->estimate('Dhaka', 'Savar', [[$item, 1]])->assertOk()->assertJsonPath('data.options.0.cost.amount', 6000);

        $rest->update(['is_active' => false]);
        $this->estimate('Feni', null, [[$item, 1]])->assertOk()
            ->assertJsonPath('data.served', false)->assertJsonPath('data.options', []);
    }

    public function test_free_delivery_threshold_uses_the_server_subtotal(): void
    {
        $zone = $this->zone('Inside Dhaka', [['district' => 'Dhaka']]);
        $this->service->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'Home delivery', 'cost' => 6000], $this->owner);
        $this->service->saveMethod($zone, null, ['type' => 'free_shipping', 'title' => 'Free delivery', 'min_order_amount' => 200000], $this->owner);
        $item = $this->product('A-1', 75000);

        $this->estimate('Dhaka', null, [[$item, 2]])->assertOk()
            ->assertJsonPath('data.subtotal.amount', 150000)
            ->assertJsonCount(1, 'data.options');
        $this->estimate('Dhaka', null, [[$item, 3]])->assertOk()
            ->assertJsonPath('data.subtotal.amount', 225000)
            ->assertJsonPath('data.options.1.type', 'free_shipping')
            ->assertJsonPath('data.options.1.cost.amount', 0);
    }

    public function test_per_class_rate_charges_each_class_once(): void
    {
        $bulky = $this->service->saveClass(null, ['name' => 'Bulky'], $this->owner);
        $small = $this->service->saveClass(null, ['name' => 'Small'], $this->owner);
        $zone = $this->zone('Everywhere else', [], catchAll: true);
        $this->service->saveMethod($zone, null, [
            'type' => 'flat_rate', 'title' => 'Courier', 'calculation' => 'class',
            'cost' => 1000, 'no_class_cost' => 5000,
            'class_costs' => [['shipping_class_id' => $bulky->id, 'cost' => 15000], ['shipping_class_id' => $small->id, 'cost' => '3000']],
        ], $this->owner);

        $cot = $this->product('COT', 900000, $bulky->id);
        $pram = $this->product('PRAM', 1500000, $bulky->id);
        $sock = $this->product('SOCK', 20000, $small->id);
        $bib = $this->product('BIB', 30000);

        // base 1000 + bulky 15000 (once for two bulky products) + small 3000 + no class 5000
        $this->estimate('Feni', null, [[$cot, 1], [$pram, 2], [$sock, 3], [$bib, 1]])->assertOk()
            ->assertJsonPath('data.options.0.cost.amount', 24000);
        $this->estimate('Feni', null, [[$sock, 1]])->assertOk()
            ->assertJsonPath('data.options.0.cost.amount', 4000);

        // Deleting a class moves its products to "no class".
        $this->service->deleteClass($small, $this->owner);
        $this->assertNull($sock->fresh()->shipping_class_id);
        $this->estimate('Feni', null, [[$sock, 1]])->assertOk()
            ->assertJsonPath('data.options.0.cost.amount', 6000);
    }

    public function test_estimate_validation_and_areas(): void
    {
        $zone = $this->zone('Inside Dhaka', [['district' => 'Dhaka']]);
        $this->service->saveMethod($zone, null, ['type' => 'flat_rate', 'title' => 'Home', 'cost' => 6000], $this->owner);
        $item = $this->product('A-1', 50000);
        $draft = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Draft', 'product_code' => 'DR-1',
            'category_ids' => [$this->category->id], 'variant' => ['regular_price' => 1000],
        ], $this->owner);

        $this->estimate('Atlantis', null, [[$item, 1]])->assertStatus(422)->assertJsonPath('error.fields.district.0', 'Choose a district from the list.');
        $this->estimate('Dhaka', 'Teknaf', [[$item, 1]])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['police_station']]]);
        $this->estimate('Dhaka', null, [[$draft, 1]])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['items']]]);
        $this->postJson('/api/v1/shipping/estimate', ['district' => 'Dhaka', 'items' => []])->assertStatus(422);
        // Client-sent prices are ignored.
        $this->postJson('/api/v1/shipping/estimate', ['district' => 'Dhaka', 'items' => [
            ['variant_id' => $item->variants()->value('id'), 'quantity' => 1, 'price' => 1],
        ]])->assertOk()->assertJsonPath('data.subtotal.amount', 50000);

        $areas = $this->getJson('/api/v1/shipping/areas')->assertOk()->json('data');
        $this->assertCount(64, $areas);
        $byName = array_column($areas, null, 'district');
        $this->assertTrue($byName['Dhaka']['served']);
        $this->assertFalse($byName['Feni']['served']);
        $this->assertContains('Savar', $byName['Dhaka']['police_stations']);
    }
}
