<?php

use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Adds the new reviews.manage permission to existing installs, so `migrate --force`
 * is the only deploy step needed. The seeder is idempotent and never changes
 * which users hold which role.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new RolesAndPermissionsSeeder)->run();
    }

    public function down(): void
    {
        // Nothing to undo: an unused permission is harmless.
    }
};
