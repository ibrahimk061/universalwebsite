<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Third-party connections (couriers, SMS, email, messaging, marketing),
 * configured under the admin "Integrations" menu like the owner's FlowTech
 * store. Secrets are encrypted with APP_KEY; plain settings are not secret.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integrations', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->unique(); // key in IntegrationCatalog
            $table->string('category', 16)->index();
            $table->string('display_name', 120)->nullable();
            $table->boolean('is_active')->default(false);
            $table->text('credentials')->nullable(); // encrypted JSON
            $table->json('settings')->nullable();
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_message', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('integration_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('integration_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 40);
            $table->string('action', 60); // e.g. create_order, send_sms, webhook
            $table->string('status', 16); // success|failed
            $table->string('message', 500)->nullable();
            $table->json('context')->nullable(); // never secrets or full personal data
            $table->timestamp('created_at')->useCurrent()->index();
            $table->index(['provider', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
        Schema::dropIfExists('integrations');
    }
};
