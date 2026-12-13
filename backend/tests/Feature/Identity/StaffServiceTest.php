<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Exceptions\StaffRuleViolation;
use App\Domain\Identity\Services\StaffService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class StaffServiceTest extends TestCase
{
    use RefreshDatabase;

    private StaffService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(StaffService::class);
    }

    public function test_create_makes_an_active_staff_member_and_logs_it_without_the_password(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();

        $staff = $this->service->create(
            ['name' => 'Rina', 'email' => 'Rina@Example.test', 'password' => 'a-long-password-123'],
            [StaffRole::OrderSupport],
            $owner,
        );

        $this->assertTrue($staff->is_staff);
        $this->assertTrue($staff->is_active);
        $this->assertSame('rina@example.test', $staff->email);
        $this->assertTrue($staff->hasRole(StaffRole::OrderSupport->value));

        $log = Activity::where('event', 'staff.created')->firstOrFail();
        $this->assertTrue($log->causer->is($owner));
        $this->assertStringNotContainsString('a-long-password-123', json_encode(Activity::all()->toArray()));
    }

    public function test_at_least_one_role_is_required(): void
    {
        $this->expectException(StaffRuleViolation::class);

        $this->service->create(['name' => 'A', 'email' => 'a@example.test', 'password' => 'a-long-password-123'], [], null);
    }

    public function test_the_last_owner_cannot_be_demoted(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $otherAdmin = User::factory()->staff(StaffRole::Manager)->create();

        $this->expectExceptionMessage('at least one active Owner');
        $this->service->update($owner, [], [StaffRole::Manager], $otherAdmin);
    }

    public function test_the_last_owner_cannot_be_deactivated(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $otherAdmin = User::factory()->staff(StaffRole::Manager)->create();

        $this->expectExceptionMessage('at least one active Owner');
        $this->service->update($owner, ['is_active' => false], [StaffRole::Owner], $otherAdmin);
    }

    public function test_an_owner_can_be_demoted_when_another_owner_remains(): void
    {
        $ownerA = User::factory()->staff(StaffRole::Owner)->create();
        $ownerB = User::factory()->staff(StaffRole::Owner)->create();

        $this->service->update($ownerB, [], [StaffRole::Manager], $ownerA);

        $this->assertFalse($ownerB->fresh()->hasRole(StaffRole::Owner->value));
        $log = Activity::where('event', 'staff.roles_changed')->firstOrFail();
        $this->assertSame(['owner'], $log->properties['old']);
        $this->assertSame(['manager'], $log->properties['new']);
    }

    public function test_staff_cannot_change_their_own_roles_or_deactivate_themselves(): void
    {
        $ownerA = User::factory()->staff(StaffRole::Owner)->create();
        User::factory()->staff(StaffRole::Owner)->create();

        try {
            $this->service->update($ownerA, [], [StaffRole::Manager], $ownerA);
            $this->fail('Self role change should be rejected');
        } catch (StaffRuleViolation $e) {
            $this->assertStringContainsString('your own roles', $e->getMessage());
        }

        $this->expectExceptionMessage('your own account');
        $this->service->update($ownerA, ['is_active' => false], [StaffRole::Owner], $ownerA);
    }

    public function test_customer_accounts_cannot_be_edited_as_staff(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $customer = User::factory()->create();

        $this->expectException(StaffRuleViolation::class);
        $this->service->update($customer, [], [StaffRole::Owner], $owner);
    }

    public function test_password_change_is_logged_without_the_password(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $staff = User::factory()->staff(StaffRole::ContentEditor)->create();

        $this->service->update($staff, ['password' => 'new-long-password-456'], [StaffRole::ContentEditor], $owner);

        $this->assertTrue(Activity::where('event', 'staff.password_changed')->exists());
        $this->assertStringNotContainsString('new-long-password-456', json_encode(Activity::all()->toArray()));
    }

    public function test_staff_sign_in_is_logged_but_customer_sign_in_is_not(): void
    {
        $staff = User::factory()->staff(StaffRole::OrderSupport)->create();
        $customer = User::factory()->create();

        event(new Login('web', $staff, false));
        event(new Login('web', $customer, false));

        $this->assertSame(1, Activity::where('event', 'staff.signed_in')->count());
        $this->assertTrue(Activity::where('event', 'staff.signed_in')->first()->subject->is($staff));
    }
}
