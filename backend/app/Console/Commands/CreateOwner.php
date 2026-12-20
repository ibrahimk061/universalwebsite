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
 *
 * Without options it asks for the details. Hosts without a terminal (cPanel
 * cron, docs/DEPLOY_CPANEL.md) pass --name, --email and --password-file: the
 * password is read from a file so it never appears in a command line or the
 * cron list, and the file is deleted after reading.
 */
class CreateOwner extends Command
{
    protected $signature = 'store:create-owner
        {--name= : Owner name (non-interactive)}
        {--email= : Owner email (non-interactive)}
        {--password-file= : File holding only the password; deleted after reading}';

    protected $description = 'Create an Owner account for the admin panel';

    public function handle(StaffService $staff): int
    {
        $nonInteractive = $this->option('name') !== null
            || $this->option('email') !== null
            || $this->option('password-file') !== null;

        if ($nonInteractive) {
            $data = $this->optionsData();
            if ($data === null) {
                return self::FAILURE;
            }
        }

        $this->call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        $data ??= [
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

    /**
     * @return array{name: string, email: string, password: string}|null
     */
    private function optionsData(): ?array
    {
        $name = trim((string) $this->option('name'));
        $email = trim((string) $this->option('email'));
        $file = (string) $this->option('password-file');

        if ($name === '' || $email === '' || $file === '') {
            $this->error('Give all three: --name, --email and --password-file.');

            return null;
        }

        $path = realpath($file);
        if ($path === false || ! is_file($path)) {
            $this->error('Password file not found.');

            return null;
        }

        // A file under the web root could be downloaded before it is deleted.
        $publicRoot = realpath(public_path());
        if ($publicRoot !== false && str_starts_with($path, $publicRoot.DIRECTORY_SEPARATOR)) {
            @unlink($path);
            $this->error('The password file must not be inside the public folder. It was deleted; create it elsewhere.');

            return null;
        }

        $password = rtrim((string) file_get_contents($path), "\r\n");
        // Never leave the password on disk, whether or not the account is created.
        @unlink($path);

        return ['name' => $name, 'email' => $email, 'password' => $password];
    }
}
