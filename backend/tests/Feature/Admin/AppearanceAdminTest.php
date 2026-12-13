<?php

namespace Tests\Feature\Admin;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Pages\Appearance\CustomisePage;
use App\Filament\Pages\Appearance\DesignPage;
use App\Filament\Pages\Appearance\OverviewPage;
use App\Filament\Pages\Appearance\ThemesPage;
use App\Filament\Resources\AppearanceVersions\AppearanceVersionResource;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AppearanceAdminTest extends TestCase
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

    public function test_pages_render_for_owner(): void
    {
        $this->signIn(StaffRole::Owner);
        $this->get(OverviewPage::getUrl())->assertOk()->assertSee('Baby & Kids')->assertSee('No logo is published');
        $this->get(ThemesPage::getUrl())->assertOk()->assertSee('Baby & Kids');
        $this->get(DesignPage::getUrl())->assertOk()->assertSee('Page background');
        $this->get(CustomisePage::getUrl())->assertOk()->assertSee('Custom CSS');
        $this->get(AppearanceVersionResource::getUrl('index'))->assertOk();
    }

    public function test_content_editor_saves_design_draft_but_cannot_publish_or_open_customise(): void
    {
        $this->signIn(StaffRole::ContentEditor);

        Livewire::test(DesignPage::class)
            ->set('data.colors.primary', '#2F6690')
            ->call('save')
            ->assertHasNoErrors()
            ->assertActionHidden('publish');
        $this->assertSame('#2F6690', app(AppearanceService::class)->draftData()['design']['colors']['primary']);

        $this->get(CustomisePage::getUrl())->assertForbidden();
    }

    public function test_manager_publishes_from_the_design_page(): void
    {
        $this->signIn(StaffRole::Manager);

        Livewire::test(DesignPage::class)->set('data.colors.primary', '#2F6690')->call('save')
            ->callAction('publish', ['note' => 'Blue'])->assertHasNoErrors();
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.design.colors.primary', '#2F6690');
    }

    public function test_bad_custom_css_shows_a_field_error(): void
    {
        $this->signIn(StaffRole::Owner);

        Livewire::test(CustomisePage::class)->set('data.custom_css', '@import url(https://x.test/a.css);')->call('save')
            ->assertHasErrors(['data.custom_css']);
    }

    public function test_order_support_has_no_appearance_access(): void
    {
        $this->signIn(StaffRole::OrderSupport);
        $this->get(OverviewPage::getUrl())->assertForbidden();
        $this->get(DesignPage::getUrl())->assertForbidden();
    }
}
