<?php

namespace Asjad\LaravelAI\Tests;

use Asjad\LaravelAI\Exceptions\AIException;
use Asjad\LaravelAI\Facades\AI;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

class OpenAIProviderTest extends TestCase
{
    public function test_chat_returns_the_reply_and_sends_the_expected_request(): void
    {
        config(['ai.model' => 'test-model']);
        $this->fakeMessage(['content' => 'Hi!']);

        $this->assertSame('Hi!', AI::chat(self::MESSAGES));

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/chat/completions'
            && $request->hasHeader('Authorization', 'Bearer test-key')
            && $request->data() === ['model' => 'test-model', 'messages' => self::MESSAGES]);
    }

    public function test_chat_returns_an_empty_string_when_the_reply_has_no_text(): void
    {
        $this->fakeMessage(['content' => null, 'tool_calls' => []]);

        $this->assertSame('', AI::chat(self::MESSAGES));
    }

    public function test_chat_throws_on_an_api_error(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Incorrect API key']], 401)]);

        $e = $this->catchAIException(fn () => AI::chat(self::MESSAGES));

        $this->assertSame(401, $e->status);
        $this->assertStringContainsString('Incorrect API key', $e->getMessage());
    }

    public function test_chat_throws_on_a_non_json_error(): void
    {
        Http::fake(['*' => Http::response('Bad gateway', 502)]);

        $e = $this->catchAIException(fn () => AI::chat(self::MESSAGES));

        $this->assertSame(502, $e->status);
        $this->assertStringContainsString('Bad gateway', $e->getMessage());
    }

    public function test_chat_throws_when_a_successful_response_has_no_message(): void
    {
        Http::fake(['*' => Http::response('<html></html>')]);

        $e = $this->catchAIException(fn () => AI::chat(self::MESSAGES));

        $this->assertStringContainsString('without a message', $e->getMessage());
    }

    public function test_connection_failures_are_wrapped(): void
    {
        Http::fake(fn () => throw new ConnectionException('timed out'));

        $e = $this->catchAIException(fn () => AI::chat(self::MESSAGES));

        $this->assertNull($e->status);
        $this->assertInstanceOf(ConnectionException::class, $e->getPrevious());
    }

    public function test_configured_timeout_is_used_for_chat_and_stream(): void
    {
        config(['ai.timeout' => 120]);
        $timeouts = [];

        Http::fake(function (Request $request, array $options) use (&$timeouts) {
            $timeouts[] = $options['timeout'];

            return isset($request['stream'])
                ? Http::response("data: [DONE]\n\n")
                : Http::response(['choices' => [['message' => ['content' => 'ok']]]]);
        });

        AI::chat(self::MESSAGES);
        $this->stream();

        $this->assertSame([120, 120], $timeouts);
    }

    public function test_stream_passes_only_text_to_the_callback(): void
    {
        $this->fakeStream(
            ": comment\r\n\r\n"
            . 'data: {"choices":[{"delta":{"role":"assistant","content":""}}]}' . "\r\n\r\n"
            . $this->delta('Hel') . $this->delta('lo')
            . 'data: {"choices":[{"delta":{},"finish_reason":"stop"}]}' . "\n\n"
            . 'data: {"choices":[],"usage":{"total_tokens":3}}' . "\n\n"
            . 'data: [DONE]'
        );

        $this->assertSame(['Hel', 'lo'], $this->stream());
        Http::assertSent(fn (Request $request) => $request['stream'] === true);
    }

    public function test_stream_joins_events_split_across_reads(): void
    {
        // Longer than one 1024-byte read, with multibyte text on the boundaries.
        $long = str_repeat('é', 3000);
        $this->fakeStream($this->delta($long) . $this->delta('0') . "data: [DONE]\n\n");

        $this->assertSame([$long, '0'], $this->stream());
    }

    public function test_stream_throws_on_an_api_error_without_calling_the_callback(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Rate limited']], 429)]);
        $pieces = [];

        $e = $this->catchAIException(function () use (&$pieces) {
            $this->stream($pieces);
        });

        $this->assertSame(429, $e->status);
        $this->assertStringContainsString('Rate limited', $e->getMessage());
        $this->assertSame([], $pieces);
    }

    public function test_stream_throws_on_an_error_sent_mid_stream(): void
    {
        $this->fakeStream($this->delta('Hel') . 'data: {"error":{"message":"Server overloaded"}}' . "\n\n");
        $pieces = [];

        $e = $this->catchAIException(function () use (&$pieces) {
            $this->stream($pieces);
        });

        $this->assertStringContainsString('Server overloaded', $e->getMessage());
        $this->assertSame(['Hel'], $pieces);
    }

    public function test_stream_throws_when_the_reply_is_cut_off(): void
    {
        $this->fakeStream($this->delta('Hel'));

        $e = $this->catchAIException(fn () => $this->stream());

        $this->assertStringContainsString('before the reply was complete', $e->getMessage());
    }

    public function test_stream_ignores_the_timed_out_flag_when_data_arrived(): void
    {
        $this->fakeStream(FnStream::decorate(Utils::streamFor($this->delta('Hi') . "data: [DONE]\n\n"), [
            'getMetadata' => fn () => true,
        ]));

        $this->assertSame(['Hi'], $this->stream());
    }

    public function test_stream_throws_when_it_stalls(): void
    {
        $this->fakeStream(FnStream::decorate(Utils::streamFor(''), [
            'eof' => fn () => false,
            'read' => fn () => '',
            'getMetadata' => fn () => true,
        ]));

        $e = $this->catchAIException(fn () => $this->stream());

        $this->assertStringContainsString('timed out', $e->getMessage());
    }

    private function stream(array &$pieces = []): array
    {
        AI::stream(self::MESSAGES, function (string $text) use (&$pieces) {
            $pieces[] = $text;
        });

        return $pieces;
    }

    private function delta(string $text): string
    {
        return 'data: ' . json_encode(['choices' => [['delta' => ['content' => $text]]]], JSON_UNESCAPED_UNICODE) . "\n\n";
    }

    private function fakeStream(string|FnStream $body): void
    {
        Http::fake(['*' => Http::response($body)]);
    }

    private function fakeMessage(array $message): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => $message]]])]);
    }

    private function catchAIException(callable $callback): AIException
    {
        try {
            $callback();
        } catch (AIException $e) {
            return $e;
        }

        $this->fail('Expected an AIException.');
    }
}
