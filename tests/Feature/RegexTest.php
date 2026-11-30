<?php

declare(strict_types=1);

use Datomatic\LaravelLogMcp\Servers\LogServer;
use Datomatic\LaravelLogMcp\Tools\QueryLogsTool;

beforeEach(function (): void {
    writeLog(
        $this->logPath(),
        logLine('2026-11-30 08:00:00', 'info', 'Order A-100 shipped'),
        logLine('2026-11-30 09:00:00', 'info', 'Order B-200 shipped'),
        logLine('2026-11-30 10:00:00', 'info', 'Path a/b processed'),
    );
});

it('rejects regex filters when they are disabled', function (): void {
    LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'regex' => 'A-\d+'])
        ->assertHasErrors(['Regex filtering is disabled']);
});

it('filters with a case-insensitive regex when enabled', function (): void {
    config()->set('log-mcp.allow_regex', true);

    $messages = collect(toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'regex' => 'order a-\d+']))['entries'])->pluck('message')->all();

    expect($messages)->toBe(['Order A-100 shipped']);
});

it('accepts unescaped slashes', function (): void {
    config()->set('log-mcp.allow_regex', true);

    $messages = collect(toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'regex' => 'a/b']))['entries'])->pluck('message')->all();

    expect($messages)->toBe(['Path a/b processed']);
});

it('rejects an invalid regex', function (): void {
    config()->set('log-mcp.allow_regex', true);

    LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'regex' => 'order ('])
        ->assertHasErrors(['Invalid regex']);
});

it('rejects a regex longer than the limit', function (): void {
    config()->set('log-mcp.allow_regex', true);
    config()->set('log-mcp.regex_max_length', 5);

    LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'regex' => 'order a-\d+'])
        ->assertHasErrors(['too long']);
});

it('aborts a regex that exceeds the backtrack limit', function (): void {
    config()->set('log-mcp.allow_regex', true);
    config()->set('log-mcp.regex_backtrack_limit', 1000);

    writeLog($this->logPath(), logLine('2026-11-30 08:00:00', 'info', str_repeat('a', 30).'!'));

    LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'regex' => '(a|aa)+$'])
        ->assertHasErrors(['too expensive']);
});
