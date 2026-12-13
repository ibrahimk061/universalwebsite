<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthCheckTest extends TestCase
{
    public function test_health_reports_ok_when_the_database_is_reachable(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertExactJson(['data' => ['status' => 'ok', 'checks' => ['database' => 'ok']]])
            ->assertHeader('X-Request-Id');
    }

    public function test_health_reports_503_without_leaking_details_when_the_database_is_down(): void
    {
        config(['database.connections.broken' => [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'port' => 1,
            'database' => 'none',
            'username' => 'none',
            'password' => 'secret-password',
        ]]);
        DB::setDefaultConnection('broken');

        $response = $this->getJson('/api/v1/health');

        $response->assertStatus(503)
            ->assertJsonPath('data.status', 'degraded')
            ->assertJsonPath('data.checks.database', 'unavailable');
        $this->assertStringNotContainsString('secret-password', $response->getContent());
        $this->assertStringNotContainsString('127.0.0.1', $response->getContent());
    }
}
