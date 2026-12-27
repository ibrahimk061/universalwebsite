<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Support\AdminNavigation;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
    }

    private function signIn(StaffRole $role): void
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);
    }

    public function test_every_admin_page_with_a_menu_entry_is_in_the_sidebar(): void
    {
        $panel = Filament::getPanel('admin');
        $known = AdminNavigation::registeredClasses();
        foreach ([...$panel->getResources(), ...$panel->getPages()] as $class) {
            if ($class === Dashboard::class || ! $class::shouldRegisterNavigation()) {
                continue;
            }
            $this->assertContains($class, $known, "{$class} is missing from AdminNavigation");
        }
    }

    public function test_owner_sees_flowtech_sections_and_add_product(): void
    {
        $this->signIn(StaffRole::Owner);

        $this->get(Dashboard::getUrl())->assertOk()
            ->assertSee('Sales')->assertSee('Add product')->assertSee('Users &amp; Roles', false)->assertSee('Settings');
    }

    public function test_content_editor_does_not_see_sales_or_settings(): void
    {
        $this->signIn(StaffRole::ContentEditor);

        $this->get(Dashboard::getUrl())->assertOk()
            ->assertSee('Appearance')->assertDontSee('Blocked phones')->assertDontSee('VAT rates');
    }

    public function test_admin_has_a_light_dark_switch_and_dark_aware_card_colours(): void
    {
        $this->signIn(StaffRole::Owner);
        $this->get('/admin')->assertOk()
            ->assertSee('bb-theme-toggle', false)
            ->assertSee("\$dispatch('theme-changed'", false)
            ->assertSee('.dark{--bb-card-bg', false);
    }
}
