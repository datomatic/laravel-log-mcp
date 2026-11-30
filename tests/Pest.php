<?php

declare(strict_types=1);

use Datomatic\LaravelLogMcp\Tests\TestCase;
use Laravel\Mcp\Server\Testing\TestResponse;

uses(TestCase::class)->in('Feature');

/**
 * A log line as written by Laravel's default LineFormatter.
 *
 * @param  array<string, mixed>  $context
 */
function logLine(string $datetime, string $level, string $message, array $context = [], string $environment = 'production'): string
{
    $encodedContext = $context === [] ? '[]' : json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    return "[{$datetime}] {$environment}.".strtoupper($level).": {$message} {$encodedContext} []\n";
}

function exceptionLine(string $datetime, string $class, string $message, string $file = '/app/app/Services/Invoice.php', int $line = 42): string
{
    return "[{$datetime}] production.ERROR: {$message} {\"userId\":7,\"exception\":\"[object] ({$class}(code: 0): {$message} at {$file}:{$line})\n"
        ."[stacktrace]\n"
        ."#0 /app/app/Http/Controllers/InvoicesController.php(25): App\\\\Services\\\\Invoice->generate()\n"
        ."#1 /app/vendor/laravel/framework/src/Illuminate/Routing/Controller.php(54): App\\\\Http\\\\Controllers\\\\InvoicesController->store()\n"
        ."#2 {main}\n"
        ."\"} []\n";
}

function writeLog(string $path, string ...$lines): void
{
    if (! is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }

    file_put_contents($path, implode('', $lines));
}

/**
 * @return array<string, mixed>
 */
function toolJson(TestResponse $response): array
{
    $content = (fn (): array => $this->response->toArray())->call($response);

    return json_decode($content['result']['content'][0]['text'], true);
}
