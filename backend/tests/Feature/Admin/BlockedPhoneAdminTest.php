<?php

namespace Tests\Feature\Admin;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Orders\Models\BlockedPhone;
use App\Domain\Orders\Services\BlockedPhoneService;
use App\Filament\Resources\BlockedPhones\BlockedPhoneResource;
use App\Filament\Resources\BlockedPhones\Pages\ManageBlockedPhones;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class BlockedPhoneAdminTest extends TestCase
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

    public function test_order_support_blocks_and_unblocks_a_number_with_audit(): void
    {
        $user = $this->signIn(StaffRole::OrderSupport);

        Livewire::test(ManageBlockedPhones::class)
            ->callAction('create', ['phone' => '01712-345678', 'reason' => 'Fake orders'])
            ->assertHasNoFormErrors();
        $row = BlockedPhone::query()->sole();
        $this->assertSame(['+8801712345678', $user->id], [$row->phone, $row->blocked_by]);
        $this->assertTrue(Activity::query()->where('log_name', 'orders')->where('causer_id', $user->id)->exists());

        // Duplicates and invalid numbers are refused.
        Livewire::test(ManageBlockedPhones::class)->callAction('create', ['phone' => '+8801712345678']);
        Livewire::test(ManageBlockedPhones::class)->callAction('create', ['phone' => '12345']);
        $this->assertSame(1, BlockedPhone::query()->count());

        Livewire::test(ManageBlockedPhones::class)->callAction(TestAction::make('unblock')->table($row));
        $this->assertSame(0, BlockedPhone::query()->count());
    }

    public function test_content_editor_cannot_see_or_change_the_block_list(): void
    {
        $editor = $this->signIn(StaffRole::ContentEditor);

        $this->get(BlockedPhoneResource::getUrl('index'))->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(BlockedPhoneService::class)->block(['phone' => '01712345678'], $editor);
    }
}
