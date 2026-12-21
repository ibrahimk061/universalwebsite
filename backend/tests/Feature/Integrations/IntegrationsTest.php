<?php

namespace Tests\Feature\Integrations;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Domain\Integrations\Exceptions\IntegrationRuleViolation;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationCatalog;
use App\Domain\Integrations\Services\IntegrationService;
use App\Filament\Resources\IntegrationLogs\IntegrationLogResource;
use App\Filament\Resources\Integrations\CourierIntegrationResource;
use App\Filament\Resources\Integrations\MarketingIntegrationResource;
use App\Filament\Resources\Integrations\Pages\ListCourierIntegrations;
use App\Filament\Resources\Integrations\Pages\ListSmsIntegrations;
use App\Filament\Resources\Integrations\SmsIntegrationResource;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class IntegrationsTest extends TestCase
{
    use RefreshDatabase;

    private IntegrationService $service;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->service = app(IntegrationService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    public function test_catalog_has_the_flowtech_providers(): void
    {
        $keys = fn (IntegrationCategory $c) => array_keys(IntegrationCatalog::forCategory($c));

        $this->assertContains('steadfast', $keys(IntegrationCategory::Courier));
        $this->assertContains('pathao', $keys(IntegrationCategory::Courier));
        $this->assertContains('carrybee', $keys(IntegrationCategory::Courier));
        $this->assertContains('bulksmsbd', $keys(IntegrationCategory::Sms));
        $this->assertContains('mimsms', $keys(IntegrationCategory::Sms));
        $this->assertContains('facebook_pixel', $keys(IntegrationCategory::Marketing));
        $this->assertContains('whatsapp', $keys(IntegrationCategory::Messaging));
        $this->assertContains('smtp', $keys(IntegrationCategory::Email));
    }

    public function test_only_the_owner_changes_integrations(): void
    {
        foreach ([StaffRole::Manager, StaffRole::OrderSupport, StaffRole::ContentEditor] as $role) {
            $actor = User::factory()->staff($role)->create();
            try {
                $this->service->save('steadfast', ['values' => ['api_key' => 'k']], $actor);
                $this->fail('Expected refusal for '.$role->value);
            } catch (IntegrationRuleViolation $e) {
                $this->assertSame('permission', $e->field);
            }
        }

        foreach ([StaffRole::Manager, StaffRole::OrderSupport] as $role) {
            $this->signIn($role);
            $this->get(CourierIntegrationResource::getUrl('index'))->assertForbidden();
            $this->get(IntegrationLogResource::getUrl('index'))->assertForbidden();
        }

        $this->signIn(StaffRole::Owner);
        $this->get(CourierIntegrationResource::getUrl('index'))->assertOk()->assertSee('Courier providers');
        $this->get(SmsIntegrationResource::getUrl('index'))->assertOk();
        $this->get(MarketingIntegrationResource::getUrl('index'))->assertOk();
        $this->get(IntegrationLogResource::getUrl('index'))->assertOk();
    }

    public function test_tracking_ids_are_checked_and_only_public_ids_reach_the_storefront(): void
    {
        $this->assertSame(['gtm_id' => null, 'ga4_id' => null, 'pixel_id' => null], $this->getJson('/api/v1/appearance')->json('data.tracking'));

        foreach ([['google_tag_manager', 'container_id', 'GTM-12<script>'], ['google_analytics', 'measurement_id', 'UA-1234'], ['facebook_pixel', 'pixel_id', 'abc123']] as [$provider, $key, $bad]) {
            try {
                $this->service->save($provider, ['is_active' => true, 'values' => [$key => $bad]], $this->owner);
                $this->fail("Should refuse {$bad}");
            } catch (IntegrationRuleViolation $e) {
                $this->assertSame($key, $e->field);
            }
        }

        $this->service->save('google_analytics', ['is_active' => true, 'values' => ['measurement_id' => 'G-ABC123XYZ', 'api_secret' => 'top-secret']], $this->owner);
        $this->service->save('facebook_pixel', ['is_active' => true, 'values' => ['pixel_id' => '123456789012', 'access_token' => 'capi-secret']], $this->owner);
        $response = $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.tracking', ['gtm_id' => null, 'ga4_id' => 'G-ABC123XYZ', 'pixel_id' => '123456789012']);
        $this->assertStringNotContainsString('secret', $response->getContent() ?: '');

        // With Tag Manager on, GA4 and Pixel run as tags inside GTM, never loaded twice.
        $this->service->save('google_tag_manager', ['is_active' => true, 'values' => ['container_id' => 'GTM-AB12CD3']], $this->owner);
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.tracking', ['gtm_id' => 'GTM-AB12CD3', 'ga4_id' => null, 'pixel_id' => null]);

        $this->service->save('google_tag_manager', ['is_active' => false], $this->owner);
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.tracking.gtm_id', null)->assertJsonPath('data.tracking.ga4_id', 'G-ABC123XYZ');
    }

    public function test_secrets_are_encrypted_kept_when_empty_and_never_logged(): void
    {
        $this->service->save('steadfast', ['is_active' => true, 'values' => ['api_key' => 'KEY-1', 'secret_key' => 'SECRET-1']], $this->owner);

        $integration = Integration::query()->where('provider', 'steadfast')->firstOrFail();
        $raw = (string) DB::table('integrations')->where('id', $integration->id)->value('credentials');
        $this->assertStringNotContainsString('SECRET-1', $raw);
        $this->assertSame('SECRET-1', $integration->credential('secret_key'));
        $this->assertArrayNotHasKey('credentials', $integration->toArray());
        $this->assertSame(IntegrationCategory::Courier, $integration->category);

        // Empty secret keeps the saved one; a new value replaces it.
        $this->service->save('steadfast', ['is_active' => true, 'values' => ['api_key' => '', 'secret_key' => 'SECRET-2']], $this->owner);
        $integration->refresh();
        $this->assertSame('KEY-1', $integration->credential('api_key'));
        $this->assertSame('SECRET-2', $integration->credential('secret_key'));

        $log = Activity::query()->where('log_name', 'integrations')->latest('id')->firstOrFail();
        $this->assertSame(['secret_key'], $log->properties['secrets_changed']);
        $this->assertSame($this->owner->id, $log->causer_id);
        $this->assertStringNotContainsString('SECRET', json_encode(Activity::query()->get()->toArray(), JSON_THROW_ON_ERROR));
    }

    public function test_required_fields_and_formats_are_checked(): void
    {
        $assert = function (string $field, callable $fn) {
            try {
                $fn();
                $this->fail("Expected violation on {$field}");
            } catch (IntegrationRuleViolation $e) {
                $this->assertSame($field, $e->field);
            }
        };

        $assert('secret_key', fn () => $this->service->save('steadfast', ['is_active' => true, 'values' => ['api_key' => 'k']], $this->owner));
        $assert('base_url', fn () => $this->service->save('steadfast', ['values' => ['base_url' => 'http://insecure.example']], $this->owner));
        $assert('environment', fn () => $this->service->save('pathao', ['values' => ['environment' => 'prod']], $this->owner));
        $assert('provider', fn () => $this->service->save('nope', [], $this->owner));

        // Saving inactive with missing keys is allowed (fill in later).
        $this->service->save('steadfast', ['values' => ['api_key' => 'k']], $this->owner);
        $this->assertFalse(Integration::query()->where('provider', 'steadfast')->value('is_active'));

        // Manual couriers have no fields.
        $this->service->save('sundarban', ['is_active' => true], $this->owner);
        $this->assertTrue((bool) Integration::query()->where('provider', 'sundarban')->value('is_active'));
    }

    public function test_owner_adds_and_configures_providers_in_the_admin(): void
    {
        $this->signIn(StaffRole::Owner);

        Livewire::test(ListSmsIntegrations::class)
            ->callAction('addProvider', [
                'provider' => 'bulksmsbd',
                'is_active' => true,
                'fields' => ['bulksmsbd' => ['api_key' => 'SMS-KEY', 'sender_id' => '8809617', 'base_url' => '']],
            ])
            ->assertNotified('Saved');

        $sms = Integration::query()->where('provider', 'bulksmsbd')->firstOrFail();
        $this->assertSame('SMS-KEY', $sms->credential('api_key'));
        $this->assertSame('8809617', $sms->setting('sender_id'));

        $this->service->save('steadfast', ['values' => ['api_key' => 'K', 'secret_key' => 'S']], $this->owner);
        $steadfast = Integration::query()->where('provider', 'steadfast')->firstOrFail();

        Livewire::test(ListCourierIntegrations::class)
            ->assertCanSeeTableRecords([$steadfast])
            ->assertCanNotSeeTableRecords([$sms])
            ->callAction(TestAction::make('configure')->table($steadfast), [
                'is_active' => true,
                'display_name' => 'Steadfast (main)',
                'fields' => ['steadfast' => ['api_key' => '', 'secret_key' => '', 'base_url' => '']],
            ])
            ->assertNotified('Saved');

        $steadfast->refresh();
        $this->assertTrue($steadfast->is_active);
        $this->assertSame('K', $steadfast->credential('api_key'));
        $this->assertSame('Steadfast (main)', $steadfast->label());
    }

    public function test_sync_log_helper_writes_a_row(): void
    {
        $integration = $this->service->save('steadfast', ['values' => ['api_key' => 'k']], $this->owner);
        IntegrationService::log($integration, 'create_order', false, 'HTTP 500', ['order' => 'BB-1']);

        $this->assertDatabaseHas('integration_logs', ['provider' => 'steadfast', 'action' => 'create_order', 'status' => 'failed']);
    }
}
