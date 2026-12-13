<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function withTwoFactor(User $user): User
    {
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();

        return $user;
    }

    public function test_customers_cannot_open_the_admin_panel(): void
    {
        $customer = User::factory()->create();

        $this->actingAs($customer)->get('/admin')->assertForbidden();
    }

    public function test_inactive_staff_cannot_open_the_admin_panel(): void
    {
        $staff = User::factory()->staff(StaffRole::OrderSupport)->inactive()->create();

        $this->actingAs($staff)->get('/admin')->assertForbidden();
    }

    public function test_staff_without_any_role_cannot_open_the_admin_panel(): void
    {
        $staff = User::factory()->staff()->create();

        $this->actingAs($staff)->get('/admin')->assertForbidden();
    }

    public function test_owner_without_two_factor_is_sent_to_two_factor_setup(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();

        $this->actingAs($owner)->get('/admin')->assertRedirectContains('/admin/multi-factor-authentication/set-up');
    }

    public function test_manager_without_two_factor_is_sent_to_two_factor_setup(): void
    {
        $manager = User::factory()->staff(StaffRole::Manager)->create();

        $this->actingAs($manager)->get('/admin/activity-log')->assertRedirectContains('/admin/multi-factor-authentication/set-up');
    }

    public function test_order_support_does_not_need_two_factor_but_cannot_see_staff_or_audit_log(): void
    {
        $support = User::factory()->staff(StaffRole::OrderSupport)->create();

        $this->actingAs($support)->get('/admin')->assertOk();
        $this->actingAs($support)->get('/admin/staff')->assertForbidden();
        $this->actingAs($support)->get('/admin/activity-log')->assertForbidden();
    }

    public function test_content_editor_cannot_manage_staff(): void
    {
        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();

        $this->actingAs($editor)->get('/admin/staff')->assertForbidden();
    }

    public function test_owner_with_two_factor_can_manage_staff_and_read_the_audit_log(): void
    {
        $owner = $this->withTwoFactor(User::factory()->staff(StaffRole::Owner)->create());

        $this->actingAs($owner)->get('/admin/staff')->assertOk();
        $this->actingAs($owner)->get('/admin/activity-log')->assertOk();
    }

    public function test_manager_with_two_factor_can_read_the_audit_log_but_not_manage_staff(): void
    {
        $manager = $this->withTwoFactor(User::factory()->staff(StaffRole::Manager)->create());

        $this->actingAs($manager)->get('/admin/activity-log')->assertOk();
        $this->actingAs($manager)->get('/admin/staff')->assertForbidden();
    }

    public function test_staff_flags_cannot_be_mass_assigned(): void
    {
        $user = User::create(['name' => 'X', 'email' => 'x@example.test', 'password' => 'secret-pass-123', 'is_staff' => true]);

        $this->assertFalse($user->fresh()->is_staff);
    }

    public function test_two_factor_secret_is_encrypted_and_hidden(): void
    {
        $owner = $this->withTwoFactor(User::factory()->staff(StaffRole::Owner)->create());

        $raw = \DB::table('users')->where('id', $owner->id)->value('app_authentication_secret');
        $this->assertNotSame('JBSWY3DPEHPK3PXP', $raw);
        $this->assertArrayNotHasKey('app_authentication_secret', $owner->toArray());
    }
}
