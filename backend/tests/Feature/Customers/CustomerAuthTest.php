<?php

namespace Tests\Feature\Customers;

use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'babyshop2026';

    /**
     * @return array<string, mixed>
     */
    private function registration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ayesha Rahman',
            'phone' => '01712345678',
            'email' => 'Ayesha@Example.com',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
        ], $overrides);
    }

    private function customer(array $attributes = []): User
    {
        return User::factory()->customer()->create(array_merge([
            'phone' => '+8801712345678',
            'email' => 'ayesha@example.com',
            'password' => Hash::make(self::PASSWORD),
        ], $attributes));
    }

    public function test_customer_can_register_with_phone_and_gets_a_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', $this->registration())
            ->assertCreated()
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.customer.phone', '+8801712345678')
            ->assertJsonPath('data.customer.email', 'ayesha@example.com')
            ->assertJsonPath('data.customer.phone_verified', false)
            ->assertJsonMissingPath('data.customer.password');

        $user = User::query()->where('phone', '+8801712345678')->sole();
        $this->assertFalse($user->is_staff);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check(self::PASSWORD, $user->password));

        $this->withToken($response->json('data.token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id);
    }

    public function test_email_is_optional_at_registration(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(['email' => null]))
            ->assertCreated()
            ->assertJsonPath('data.customer.email', null);
    }

    public function test_registration_cannot_set_staff_or_inactive_flags(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration(['is_staff' => true, 'is_active' => false]))
            ->assertCreated();

        $user = User::query()->where('phone', '+8801712345678')->sole();
        $this->assertFalse($user->is_staff);
        $this->assertTrue($user->is_active);
    }

    public function test_registration_rejects_a_phone_already_used_in_another_format(): void
    {
        $this->customer();

        $this->postJson('/api/v1/auth/register', $this->registration(['phone' => '+880 1712-345678', 'email' => null]))
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['fields' => ['phone']]]);
    }

    public function test_registration_validates_input(): void
    {
        $this->postJson('/api/v1/auth/register', [
            'name' => '',
            'phone' => '12345',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'different',
        ])
            ->assertUnprocessable()
            ->assertJsonStructure(['error' => ['fields' => ['name', 'phone', 'email', 'password']]]);
    }

    public function test_customer_can_log_in_with_phone_in_any_format_or_email(): void
    {
        $this->customer();

        foreach (['01712345678', '+8801712345678', 'AYESHA@example.com'] as $login) {
            $this->postJson('/api/v1/auth/login', ['login' => $login, 'password' => self::PASSWORD])
                ->assertOk()
                ->assertJsonStructure(['data' => ['token', 'expires_in_minutes', 'customer' => ['id', 'phone']]]);
        }
    }

    public function test_wrong_password_and_unknown_account_give_the_same_error(): void
    {
        $this->customer();

        $wrong = $this->postJson('/api/v1/auth/login', ['login' => '01712345678', 'password' => 'wrong-pass1'])
            ->assertUnprocessable();
        $unknown = $this->postJson('/api/v1/auth/login', ['login' => '01899999999', 'password' => 'wrong-pass1'])
            ->assertUnprocessable();

        $this->assertSame($wrong->json('error.fields'), $unknown->json('error.fields'));
    }

    public function test_inactive_customer_cannot_log_in(): void
    {
        $this->customer(['is_active' => false]);

        $this->postJson('/api/v1/auth/login', ['login' => '01712345678', 'password' => self::PASSWORD])
            ->assertUnprocessable();
    }

    public function test_staff_cannot_log_in_through_the_customer_api(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        User::factory()->staff(StaffRole::Owner)->create([
            'email' => 'owner@example.com',
            'password' => Hash::make(self::PASSWORD),
        ]);

        $this->postJson('/api/v1/auth/login', ['login' => 'owner@example.com', 'password' => self::PASSWORD])
            ->assertUnprocessable();
    }

    public function test_me_requires_a_token(): void
    {
        $this->getJson('/api/v1/me')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');

        // A browser-style request without Accept: application/json must not redirect.
        $this->get('/api/v1/me')->assertUnauthorized();
    }

    public function test_token_stops_working_when_account_is_deactivated(): void
    {
        $user = $this->customer();
        $token = $user->createToken('storefront', ['customer'])->plainTextToken;

        $user->forceFill(['is_active' => false])->save();

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_token_without_customer_ability_is_rejected(): void
    {
        $token = $this->customer()->createToken('other', ['something-else'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_staff_token_is_rejected_on_customer_routes(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $staff = User::factory()->staff(StaffRole::Manager)->create();
        $token = $staff->createToken('x', ['customer'])->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_expired_token_is_rejected(): void
    {
        $user = $this->customer();
        $token = $user->createToken('storefront', ['customer'], now()->subMinute())->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_admin_session_does_not_authenticate_the_customer_api(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);
        $staff = User::factory()->staff(StaffRole::Owner)->create();

        $this->actingAs($staff, 'web')->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = $this->customer();
        $first = $user->createToken('phone', ['customer'])->plainTextToken;
        $second = $user->createToken('laptop', ['customer'])->plainTextToken;

        $this->withToken($first)->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertSame(1, $user->tokens()->count());
        $this->app['auth']->forgetGuards();

        $this->withToken($first)->getJson('/api/v1/me')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($second)->getJson('/api/v1/me')->assertOk();
    }

    public function test_login_is_rate_limited_per_identifier(): void
    {
        RateLimiter::clear('auth');
        $this->customer();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => '01712345678', 'password' => 'wrong-pass1'])
                ->assertUnprocessable();
        }

        // Same account in another format still counts against the same limit.
        $this->postJson('/api/v1/auth/login', ['login' => '+8801712345678', 'password' => self::PASSWORD])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'rate_limited')
            ->assertHeader('Retry-After');
    }

    public function test_customer_registration_is_not_written_to_the_staff_audit_log(): void
    {
        $this->postJson('/api/v1/auth/register', $this->registration())->assertCreated();

        $this->assertDatabaseCount('activity_log', 0);
    }
}
