<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_and_admin_send_security_headers(): void
    {
        foreach (['/api/v1/appearance', '/admin/login'] as $url) {
            $response = $this->get($url);
            $response->assertOk();
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
            $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
            $this->assertStringContainsString("frame-ancestors 'self'", (string) $response->headers->get('Content-Security-Policy'));
            $response->assertHeaderMissing('X-Powered-By');
        }
    }

    public function test_cors_allows_only_the_storefront(): void
    {
        $store = config('store.storefront_url');

        $this->get('/api/v1/appearance', ['Origin' => $store])->assertHeader('Access-Control-Allow-Origin', $store);
        // Another site never gets its own origin (or *) back, so browsers refuse it.
        $other = $this->get('/api/v1/appearance', ['Origin' => 'https://evil.example']);
        $this->assertNotContains($other->headers->get('Access-Control-Allow-Origin'), ['*', 'https://evil.example']);
    }
}
