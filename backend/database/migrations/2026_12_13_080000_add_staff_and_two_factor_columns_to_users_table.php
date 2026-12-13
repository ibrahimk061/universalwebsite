<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Staff and customers share this table; only staff can reach the admin panel.
            $table->boolean('is_staff')->default(false)->after('password');
            $table->boolean('is_active')->default(true)->after('is_staff');
            // Filament app-based two-factor authentication (stored encrypted by the model).
            $table->text('app_authentication_secret')->nullable()->after('remember_token');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
            $table->index(['is_staff', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_staff', 'is_active']);
            $table->dropColumn(['is_staff', 'is_active', 'app_authentication_secret', 'app_authentication_recovery_codes']);
        });
    }
};
