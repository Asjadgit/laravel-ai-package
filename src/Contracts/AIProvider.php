<?php

namespace Asjad\LaravelAI\Contracts;

interface AIProvider
{
    /**
     * @throws \Asjad\LaravelAI\Exceptions\AIException
     */
    public function chat(array $messages): string;

    /**
     * Pass each piece of reply text to the callback as it arrives.
     *
     * @param callable(string): mixed $callback
     *
     * @throws \Asjad\LaravelAI\Exceptions\AIException
     */
    public function stream(array $messages, callable $callback): void;
}
