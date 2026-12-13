<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Resources\Staff\Pages\CreateStaff;
use App\Filament\Resources\Staff\Pages\EditStaff;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StaffAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->owner->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($this->owner);
        Filament::setCurrentPanel('admin');
    }

    public function test_owner_can_create_a_staff_member_with_a_role(): void
    {
        Livewire::test(CreateStaff::class)
            ->fillForm([
                'name' => 'Karim',
                'email' => 'karim@example.test',
                'password' => 'a-long-password-123',
                'role_values' => [StaffRole::OrderSupport->value],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $karim = User::where('email', 'karim@example.test')->firstOrFail();
        $this->assertTrue($karim->is_staff);
        $this->assertTrue($karim->hasRole(StaffRole::OrderSupport->value));
    }

    public function test_weak_passwords_and_missing_roles_are_rejected(): void
    {
        Livewire::test(CreateStaff::class)
            ->fillForm([
                'name' => 'Weak',
                'email' => 'weak@example.test',
                'password' => 'short',
                'role_values' => [],
            ])
            ->call('create')
            ->assertHasFormErrors(['password', 'role_values']);

        $this->assertFalse(User::where('email', 'weak@example.test')->exists());
    }

    public function test_owner_cannot_demote_themselves_through_the_form(): void
    {
        Livewire::test(EditStaff::class, ['record' => $this->owner->getRouteKey()])
            ->fillForm(['role_values' => [StaffRole::Manager->value]])
            ->call('save')
            ->assertNotified();

        $this->assertTrue($this->owner->fresh()->hasRole(StaffRole::Owner->value));
    }

    public function test_owner_can_deactivate_another_staff_member(): void
    {
        $staff = User::factory()->staff(StaffRole::ContentEditor)->create();

        Livewire::test(EditStaff::class, ['record' => $staff->getRouteKey()])
            ->fillForm(['is_active' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_customer_accounts_are_not_listed_or_editable_as_staff(): void
    {
        $customer = User::factory()->create();

        $this->get('/admin/staff')->assertOk()->assertDontSee($customer->email);
        $this->get("/admin/staff/{$customer->id}/edit")->assertNotFound();
    }
}
