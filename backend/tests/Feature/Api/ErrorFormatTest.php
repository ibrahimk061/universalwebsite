<?php

namespace Tests\Feature\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ErrorFormatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::prefix('api/v1/_test')->group(function () {
            Route::post('/validate', fn (Request $request) => $request->validate(['phone' => 'required']));
            Route::get('/boom', fn () => throw new RuntimeException('DB password is hunter2'));
            Route::get('/forbidden', fn () => abort(403));
        });
    }

    public function test_unknown_api_route_returns_not_found_envelope(): void
    {
        $this->getJson('/api/v1/does-not-exist')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'not_found')
            ->assertJsonStructure(['error' => ['code', 'message', 'request_id']]);
    }

    public function test_validation_errors_use_the_envelope_with_fields(): void
    {
        $this->postJson('/api/v1/_test/validate', [])
            ->assertUnprocessable()
            ->assertJsonPath('error.code', 'validation_failed')
            ->assertJsonStructure(['error' => ['fields' => ['phone']]]);
    }

    public function test_server_errors_hide_internal_messages_and_traces(): void
    {
        config(['app.debug' => true]); // even with debug on, API errors stay generic

        $response = $this->getJson('/api/v1/_test/boom');

        $response->assertStatus(500)->assertJsonPath('error.code', 'server_error');
        $this->assertStringNotContainsString('hunter2', $response->getContent());
        $this->assertStringNotContainsString('trace', $response->getContent());
    }

    public function test_forbidden_returns_forbidden_code(): void
    {
        $this->getJson('/api/v1/_test/forbidden')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'forbidden');
    }

    public function test_request_id_is_echoed_in_header_and_body(): void
    {
        $id = 'abc12345-test';

        $this->getJson('/api/v1/does-not-exist', ['X-Request-Id' => $id])
            ->assertHeader('X-Request-Id', $id)
            ->assertJsonPath('error.request_id', $id);
    }

    public function test_unsafe_request_id_is_replaced(): void
    {
        $response = $this->getJson('/api/v1/does-not-exist', ['X-Request-Id' => "bad\nvalue<script>"]);

        $this->assertMatchesRegularExpression('/^[0-9a-f\-]{36}$/', $response->headers->get('X-Request-Id'));
    }
}
