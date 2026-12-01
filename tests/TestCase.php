<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'pixelforge.base_url' => 'https://pixelforge.test/v1',
            'pixelforge.api_key' => 'test-key',
            'pixelforge.webhook_secret' => 'whsec_test',
        ]);

        Http::preventStrayRequests();
        Http::fake(['pixelforge.test/v1/pricing' => Http::response(config('pixelforge.fallback_pricing'))]);
    }
}
