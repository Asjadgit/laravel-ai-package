<?php

namespace Asjad\LaravelAI\Tests;

use Asjad\LaravelAI\Facades\AI;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;

class AIManagerTest extends TestCase
{
    public function test_unknown_driver_is_rejected_without_calling_openai(): void
    {
        Http::fake();
        config(['ai.driver' => 'claude']);

        try {
            AI::chat(self::MESSAGES);
            $this->fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('[claude]', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_mock_driver_chats_and_streams_the_same_text_without_http(): void
    {
        Http::fake();
        config(['ai.driver' => 'mock']);

        $pieces = [];
        AI::stream(self::MESSAGES, function (string $text) use (&$pieces) {
            $pieces[] = $text;
        });

        $this->assertSame('Mock AI Response: Hello there', AI::chat(self::MESSAGES));
        $this->assertSame('Mock AI Response: Hello there', implode('', $pieces));
        $this->assertGreaterThan(1, count($pieces));
        Http::assertNothingSent();
    }
}
