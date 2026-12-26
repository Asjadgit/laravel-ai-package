<?php

namespace Asjad\LaravelAI\Drivers;

use Asjad\LaravelAI\Contracts\AIProvider;

class MockProvider implements AIProvider
{
    public function chat(array $messages): string
    {
        return 'Mock AI Response: ' . collect($messages)->last()['content'];
    }

    public function stream(array $messages, callable $callback): void
    {
        // Split before each space, so the pieces join back into the chat() reply.
        foreach (explode("\0", str_replace(' ', "\0 ", $this->chat($messages))) as $text) {
            $callback($text);
        }
    }
}
