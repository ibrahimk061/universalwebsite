<?php

namespace Tests\Feature\Customers;

use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_sends_a_storefront_link_to_a_customer(): void
    {
        Notification::fake();
        config(['store.storefront_url' => 'https://shop.example']);
        $user = User::factory()->customer()->create(['email' => 'mum@example.com']);

        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'MUM@example.com'])
            ->assertStatus(202);

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            $url = $n->toMail($user)->actionUrl;

            return str_starts_with($url, 'https://shop.example/reset-password?token=')
                && str_contains($url, 'email=mum%40example.com');
        });
    }

    public function test_forgot_password_gives_the_same_answer_for_unknown_staff_and_inactive_accounts(): void
    {
        Notification::fake();
        $this->seed(RolesAndPermissionsSeeder::class);
        User::factory()->staff(StaffRole::Owner)->create(['email' => 'owner@example.com']);
        User::factory()->customer()->inactive()->create(['email' => 'off@example.com']);

        $bodies = [];
        foreach (['nobody@example.com', 'owner@example.com', 'off@example.com'] as $email) {
            $bodies[] = $this->postJson('/api/v1/auth/password/forgot', ['email' => $email])
                ->assertStatus(202)
                ->json();
        }

        $this->assertCount(1, array_unique(array_map('serialize', $bodies)));
        Notification::assertNothingSent();
    }

    public function test_customer_can_reset_password_and_all_tokens_are_revoked(): void
    {
        $user = User::factory()->customer()->create(['email' => 'mum@example.com']);
        $user->createToken('phone', ['customer']);
        $token = Password::broker()->createToken($user);

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'mum@example.com',
            'token' => $token,
            'password' => 'newpassword9',
            'password_confirmation' => 'newpassword9',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('newpassword9', $user->password));
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_invalid_reset_token_is_rejected(): void
    {
        User::factory()->customer()->create(['email' => 'mum@example.com']);

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'mum@example.com',
            'token' => 'not-a-real-token',
            'password' => 'newpassword9',
            'password_confirmation' => 'newpassword9',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['fields' => ['token']]]);
    }

    public function test_staff_password_cannot_be_reset_through_the_customer_api(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $staff = User::factory()->staff(StaffRole::Owner)->create(['email' => 'owner@example.com']);
        $token = Password::broker()->createToken($staff);

        $this->postJson('/api/v1/auth/password/reset', [
            'email' => 'owner@example.com',
            'token' => $token,
            'password' => 'newpassword9',
            'password_confirmation' => 'newpassword9',
        ])->assertUnprocessable();

        $this->assertFalse(Hash::check('newpassword9', $staff->refresh()->password));
    }
}
