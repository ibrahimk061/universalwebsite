<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateOwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_roles_and_creates_an_owner(): void
    {
        $this->artisan('store:create-owner')
            ->expectsQuestion('Name', 'Ibrahim')
            ->expectsQuestion('Email', 'owner@example.test')
            ->expectsQuestion('Password (min 12 characters, letters and numbers)', 'a-long-password-123')
            ->assertSuccessful();

        $owner = User::where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue($owner->is_staff);
        $this->assertTrue($owner->hasRole(StaffRole::Owner->value));
    }

    public function test_it_rejects_a_weak_password(): void
    {
        $this->artisan('store:create-owner')
            ->expectsQuestion('Name', 'Ibrahim')
            ->expectsQuestion('Email', 'owner@example.test')
            ->expectsQuestion('Password (min 12 characters, letters and numbers)', 'short')
            ->assertFailed();

        $this->assertFalse(User::where('email', 'owner@example.test')->exists());
    }
}
