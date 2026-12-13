<?php

namespace Tests\Feature\Customers;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        return $user->createToken('storefront', ['customer'])->plainTextToken;
    }

    public function test_customer_can_update_name_and_email(): void
    {
        $user = User::factory()->customer()->create(['email' => 'old@example.com']);

        $this->withToken($this->tokenFor($user))
            ->patchJson('/api/v1/me', ['name' => 'New Name', 'email' => 'New@Example.com'])
            ->assertOk()
            ->assertJsonPath('data.name', 'New Name')
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.email_verified', false);
    }

    public function test_phone_and_protected_flags_cannot_be_changed_here(): void
    {
        $user = User::factory()->customer()->create(['phone' => '+8801712345678']);

        $this->withToken($this->tokenFor($user))
            ->patchJson('/api/v1/me', ['phone' => '01899999999', 'is_staff' => true, 'is_active' => false])
            ->assertOk();

        $user->refresh();
        $this->assertSame('+8801712345678', $user->phone);
        $this->assertFalse($user->is_staff);
        $this->assertTrue($user->is_active);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->customer()->create(['email' => 'taken@example.com']);
        $user = User::factory()->customer()->create();

        $this->withToken($this->tokenFor($user))
            ->patchJson('/api/v1/me', ['email' => 'TAKEN@example.com'])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['fields' => ['email']]]);
    }

    public function test_customer_can_remove_their_email(): void
    {
        $user = User::factory()->customer()->create();

        $this->withToken($this->tokenFor($user))
            ->patchJson('/api/v1/me', ['email' => null])
            ->assertOk()
            ->assertJsonPath('data.email', null);
    }
}
