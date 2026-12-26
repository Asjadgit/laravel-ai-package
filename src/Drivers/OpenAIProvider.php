<?php

namespace Asjad\LaravelAI\Drivers;

use Asjad\LaravelAI\Contracts\AIProvider;
use Asjad\LaravelAI\Exceptions\AIException;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

class OpenAIProvider implements AIProvider
{
    public function chat(array $messages): string
    {
        $message = data_get($this->send($messages)->json(), 'choices.0.message');

        if (!is_array($message)) {
            throw new AIException('OpenAI returned a response without a message.');
        }

        // Content is null when the model replies without text, e.g. with a tool call.
        return $message['content'] ?? '';
    }

    public function stream(array $messages, callable $callback): void
    {
        $response = $this->send($messages, true);

        foreach ($this->lines($response->toPsrResponse()->getBody()) as $line) {
            if (!str_starts_with($line, 'data:')) {
                continue;
            }

            $data = trim(substr($line, 5));

            if ($data === '[DONE]') {
                return;
            }

            $event = json_decode($data, true);

            if (isset($event['error'])) {
                throw new AIException('OpenAI stream failed: ' . $this->errorMessage($event, $data));
            }

            $text = data_get($event, 'choices.0.delta.content');

            if (is_string($text) && $text !== '') {
                $callback($text);
            }
        }

        throw new AIException('OpenAI stream ended before the reply was complete.');
    }

    protected function send(array $messages, bool $stream = false): Response
    {
        $payload = [
            'model' => config('ai.model', 'gpt-4o-mini'),
            'messages' => $messages,
        ];

        if ($stream) {
            $payload['stream'] = true;
        }

        try {
            $response = Http::withToken(config('ai.api_key'))
                ->timeout((int) config('ai.timeout', 30))
                ->withOptions(['stream' => $stream])
                ->post('https://api.openai.com/v1/chat/completions', $payload);
        } catch (ConnectionException $e) {
            throw new AIException('Could not reach OpenAI: ' . $e->getMessage(), previous: $e);
        }

        if (!$response->successful()) {
            throw new AIException(
                "OpenAI request failed ({$response->status()}): " . $this->errorMessage($response->json(), $response->body()),
                $response->status(),
            );
        }

        return $response;
    }

    /**
     * Network reads can end anywhere, so buffer them and yield only whole lines.
     *
     * @return Generator<string>
     */
    protected function lines(StreamInterface $body): Generator
    {
        $buffer = '';

        while (!$body->eof()) {
            try {
                $chunk = $body->read(1024);
            } catch (RuntimeException $e) {
                throw new AIException('Lost connection to OpenAI: ' . $e->getMessage(), previous: $e);
            }

            // A stalled stream never reaches eof. PHP can also set timed_out on
            // a read that did return data, so only an empty read counts.
            if ($chunk === '' && $body->getMetadata('timed_out')) {
                throw new AIException('OpenAI stream timed out.');
            }

            $buffer .= $chunk;

            while (($end = strpos($buffer, "\n")) !== false) {
                yield rtrim(substr($buffer, 0, $end), "\r");

                $buffer = substr($buffer, $end + 1);
            }
        }

        if ($buffer !== '') {
            yield $buffer;
        }
    }

    protected function errorMessage(mixed $json, string $fallback): string
    {
        $message = data_get($json, 'error.message');

        return is_string($message) && $message !== '' ? $message : $fallback;
    }
}
