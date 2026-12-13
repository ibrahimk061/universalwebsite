<?php

namespace App\Console\Commands;

use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Services\StaffService;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates the first Owner on a new store. Further staff are added from the
 * admin panel (Staff & Security → Staff).
 */
class CreateOwner extends Command
{
    protected $signature = 'store:create-owner';

    protected $description = 'Create an Owner account for the admin panel';

    public function handle(StaffService $staff): int
    {
        $this->call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $data = [
            'name' => text('Name', required: true),
            'email' => text('Email', required: true),
            'password' => password('Password (min 12 characters, letters and numbers)', required: true),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:'.User::class.',email'],
            'password' => ['required', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = $staff->create($validator->validated(), [StaffRole::Owner], null);
        $this->info("Owner {$user->email} created. Sign in at /admin and set up two-factor login.");

        return self::SUCCESS;
    }
}
