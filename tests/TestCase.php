<?php

namespace Asjad\LaravelAI\Tests;

use Asjad\LaravelAI\AIServiceProvider;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected const MESSAGES = [['role' => 'user', 'content' => 'Hello there']];

    protected function setUp(): void
    {
        parent::setUp();

        config(['ai.driver' => 'openai', 'ai.api_key' => 'test-key']);

        Http::preventStrayRequests();
    }

    protected function getPackageProviders($app): array
    {
        return [AIServiceProvider::class];
    }
}
