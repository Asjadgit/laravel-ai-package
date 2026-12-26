# laravel-ai-package

A small Laravel package for chatting with an AI model through one simple API, with streaming and a mock driver for working without an API key.

It is at an early stage. These drivers are available:

| Driver | Use |
| --- | --- |
| `openai` | OpenAI chat completions (default) |
| `mock` | Echoes the last message back, with no API key or network calls |

Other providers, local models and tool calling are not supported yet.

## Requirements

- Laravel 12 with PHP 8.2 or later, or Laravel 13 with PHP 8.3 or later

The package uses the `ai` config key and `config/ai.php`, as does the official `laravel/ai` package, so don't install both in one app.

## Installation

The package is not on Packagist, so add the repository first:

```bash
composer config repositories.laravel-ai-package vcs https://github.com/Asjadgit/laravel-ai-package
composer require asjadgit/laravel-ai-package:^0.1
```

Set these in your `.env`:

```env
AI_DRIVER=openai
AI_API_KEY=your-openai-key
AI_MODEL=gpt-4o-mini
```

To change the timeout (30 seconds by default), publish the config file and edit `config/ai.php`:

```bash
php artisan vendor:publish --tag=ai-config
```

## Usage

```php
use Asjad\LaravelAI\Facades\AI;

$messages = [
    ['role' => 'user', 'content' => 'Write a haiku about Laravel.'],
];

$reply = AI::chat($messages);
```

`chat()` returns the reply text, or an empty string if the model replied without text.

### Streaming

The callback receives each piece of text as it arrives:

```php
AI::stream($messages, function (string $text) {
    echo $text;
    flush();
});
```

When streaming, the timeout limits the wait for more data, not the whole reply.

### Errors

Failed requests, connection problems and incomplete streams throw an `AIException`:

```php
use Asjad\LaravelAI\Exceptions\AIException;

try {
    $reply = AI::chat($messages);
} catch (AIException $e) {
    report($e);

    $e->status; // HTTP status such as 401 or 429, or null if there was no error response
}
```

If a stream fails partway through, your callback may already have received part of the reply.

An unknown `AI_DRIVER` throws an `InvalidArgumentException`.

## Testing

```bash
composer install
composer test
```

## License

Released under the [MIT License](LICENSE).
