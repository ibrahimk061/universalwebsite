<?php

namespace Tests\Feature\Api;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class StorefrontClientIpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/api/v1/_test/ip', fn () => response()->json(['ip' => request()->ip()]));
    }

    public function test_storefront_with_the_secret_passes_the_shopper_ip(): void
    {
        config(['store.storefront_secret' => str_repeat('s', 40)]);

        $this->getJson('/api/v1/_test/ip', ['X-Storefront-Secret' => str_repeat('s', 40), 'X-Client-IP' => '203.0.113.7'])
            ->assertJsonPath('ip', '203.0.113.7');
    }

    public function test_the_header_is_ignored_without_the_secret_or_with_a_bad_ip(): void
    {
        config(['store.storefront_secret' => str_repeat('s', 40)]);

        $this->getJson('/api/v1/_test/ip', ['X-Client-IP' => '203.0.113.7'])->assertJsonPath('ip', '127.0.0.1');
        $this->getJson('/api/v1/_test/ip', ['X-Storefront-Secret' => 'wrong', 'X-Client-IP' => '203.0.113.7'])->assertJsonPath('ip', '127.0.0.1');
        $this->getJson('/api/v1/_test/ip', ['X-Storefront-Secret' => str_repeat('s', 40), 'X-Client-IP' => 'not-an-ip'])->assertJsonPath('ip', '127.0.0.1');

        config(['store.storefront_secret' => null]);
        $this->getJson('/api/v1/_test/ip', ['X-Storefront-Secret' => '', 'X-Client-IP' => '203.0.113.7'])->assertJsonPath('ip', '127.0.0.1');
    }
}
