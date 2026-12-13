<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Shipping\Enums\ShippingMethodType;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Services\ShippingService;
use App\Filament\Resources\ShippingClasses\Pages\ManageShippingClasses;
use App\Filament\Resources\ShippingClasses\ShippingClassResource;
use App\Filament\Resources\ShippingZones\Pages\CreateShippingZone;
use App\Filament\Resources\ShippingZones\Pages\EditShippingZone;
use App\Filament\Resources\ShippingZones\RelationManagers\MethodsRelationManager;
use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShippingAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    public function test_only_owner_and_manager_open_delivery_pages(): void
    {
        $this->signIn(StaffRole::Manager);
        $this->get(ShippingZoneResource::getUrl('index'))->assertOk();
        $this->get(ShippingClassResource::getUrl('index'))->assertOk();

        foreach ([StaffRole::OrderSupport, StaffRole::ContentEditor] as $role) {
            $this->signIn($role);
            $this->get(ShippingZoneResource::getUrl('index'))->assertForbidden();
            $this->get(ShippingClassResource::getUrl('index'))->assertForbidden();
        }
    }

    public function test_zone_is_created_and_edited_with_districts_and_police_stations(): void
    {
        $owner = $this->signIn(StaffRole::Owner);

        Livewire::test(CreateShippingZone::class)
            ->fillForm(['name' => 'Inside Dhaka', 'is_active' => true, 'regions' => [
                ['district' => 'Dhaka', 'police_station' => null],
                ['district' => 'Gazipur', 'police_station' => 'Tongi'],
            ]])
            ->call('create')
            ->assertHasNoFormErrors();

        $zone = ShippingZone::query()->where('name', 'Inside Dhaka')->firstOrFail();
        $this->assertEqualsCanonicalizing(['Dhaka|', 'Gazipur|Tongi'],
            $zone->regions->map(fn ($r) => $r->district.'|'.$r->police_station)->all());

        app(ShippingService::class)->saveZone(null, ['name' => 'Feni', 'regions' => [['district' => 'Feni']]], $owner);

        Livewire::test(EditShippingZone::class, ['record' => $zone->getRouteKey()])
            ->assertSet('data.regions', fn (array $regions) => collect($regions)->pluck('police_station', 'district')->all() === ['Dhaka' => null, 'Gazipur' => 'Tongi'])
            ->fillForm(['regions' => [['district' => 'Feni', 'police_station' => null]]])
            ->call('save')
            ->assertHasFormErrors(['regions']);
    }

    public function test_delivery_options_are_added_in_taka(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $zone = app(ShippingService::class)->saveZone(null, ['name' => 'Inside Dhaka', 'regions' => [['district' => 'Dhaka']]], $owner);
        $class = app(ShippingService::class)->saveClass(null, ['name' => 'Bulky'], $owner);

        Livewire::test(MethodsRelationManager::class, ['ownerRecord' => $zone, 'pageClass' => EditShippingZone::class])
            ->callAction(TestAction::make('create')->table(), [
                'type' => 'flat_rate', 'title' => 'Home delivery', 'calculation' => 'class',
                'cost' => '10', 'no_class_cost' => '60',
                'class_costs' => [['shipping_class_id' => $class->id, 'cost' => '1,200.50']],
            ])
            ->assertHasNoFormErrors();

        $method = $zone->methods()->with('classCosts')->firstOrFail();
        $this->assertSame(ShippingMethodType::FlatRate, $method->type);
        $this->assertSame(1000, $method->cost);
        $this->assertSame(6000, $method->no_class_cost);
        $this->assertSame(120050, $method->classCosts->first()->cost);

        Livewire::test(ManageShippingClasses::class)
            ->callAction('create', ['name' => 'Bulky', 'slug' => ''])
            ->assertNotified();
        $this->assertSame(1, ShippingClass::query()->count());
    }
}
