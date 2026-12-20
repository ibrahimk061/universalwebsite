<?php

namespace Tests\Feature\Identity;

use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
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

    public function test_it_creates_an_owner_from_options_and_deletes_the_password_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'owner');
        file_put_contents($file, "a-long-password-123\n");

        $this->artisan('store:create-owner', [
            '--name' => 'Ibrahim',
            '--email' => 'owner@example.test',
            '--password-file' => $file,
        ])->assertSuccessful();

        $this->assertFileDoesNotExist($file);
        $owner = User::where('email', 'owner@example.test')->firstOrFail();
        $this->assertTrue($owner->hasRole(StaffRole::Owner->value));
        $this->assertTrue(Hash::check('a-long-password-123', $owner->password));
    }

    public function test_options_still_reject_a_weak_password_and_delete_the_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'owner');
        file_put_contents($file, 'short');

        $this->artisan('store:create-owner', [
            '--name' => 'Ibrahim',
            '--email' => 'owner@example.test',
            '--password-file' => $file,
        ])->assertFailed();

        $this->assertFileDoesNotExist($file);
        $this->assertFalse(User::where('email', 'owner@example.test')->exists());
    }

    public function test_options_need_all_three_values(): void
    {
        $this->artisan('store:create-owner', ['--email' => 'owner@example.test'])->assertFailed();
        $this->artisan('store:create-owner', [
            '--name' => 'Ibrahim',
            '--email' => 'owner@example.test',
            '--password-file' => '/nonexistent/owner-password',
        ])->assertFailed();

        $this->assertFalse(User::where('email', 'owner@example.test')->exists());
    }

    public function test_it_refuses_a_password_file_inside_the_public_folder(): void
    {
        $file = public_path('owner-password-test.txt');
        file_put_contents($file, 'a-long-password-123');

        try {
            $this->artisan('store:create-owner', [
                '--name' => 'Ibrahim',
                '--email' => 'owner@example.test',
                '--password-file' => $file,
            ])->assertFailed();

            $this->assertFileDoesNotExist($file);
            $this->assertFalse(User::where('email', 'owner@example.test')->exists());
        } finally {
            @unlink($file);
        }
    }
}
