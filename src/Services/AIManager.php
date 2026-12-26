<?php

namespace Asjad\LaravelAI\Services;

use Asjad\LaravelAI\Contracts\AIProvider;
use Asjad\LaravelAI\Drivers\MockProvider;
use Asjad\LaravelAI\Drivers\OpenAIProvider;
use InvalidArgumentException;

class AIManager
{
    protected AIProvider $driver;

    public function __construct()
    {
        $this->driver = $this->resolveDriver();
    }

    protected function resolveDriver(): AIProvider
    {
        $driver = config('ai.driver', 'openai');

        return match ($driver) {
            'mock' => new MockProvider(),
            'openai' => new OpenAIProvider(),
            default => throw new InvalidArgumentException("AI driver [{$driver}] is not supported. Use openai or mock."),
        };
    }

    public function chat(array $messages): string
    {
        return $this->driver->chat($messages);
    }

    public function stream(array $messages, callable $callback): void
    {
        $this->driver->stream($messages, $callback);
    }
}
