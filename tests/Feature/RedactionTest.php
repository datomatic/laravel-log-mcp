<?php

declare(strict_types=1);

use Datomatic\LaravelLogMcp\Servers\LogServer;
use Datomatic\LaravelLogMcp\Tools\GetLogEntryTool;
use Datomatic\LaravelLogMcp\Tools\QueryLogsTool;

beforeEach(function (): void {
    writeLog(
        $this->logPath(),
        logLine('2026-11-30 08:00:00', 'info', 'Login attempt', ['email' => 'mario@example.com', 'password' => 'hunter2', 'api_token' => 'abc123', 'attempts' => 3]),
        logLine('2026-11-30 09:00:00', 'info', 'Calling https://api.test/v1?client_secret=s3cr3t&page=2 with Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl'),
        logLine('2026-11-30 10:00:00', 'info', 'Hash $2y$12$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZ01234 stored'),
    );
});

it('redacts sensitive context keys', function (): void {
    $context = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'search' => 'Login attempt']))['entries'][0]['context'];

    expect($context)->toBe([
        'email' => 'mario@example.com',
        'password' => '[REDACTED]',
        'api_token' => '[REDACTED]',
        'attempts' => 3,
    ]);
});

it('redacts query string secrets, bearer tokens and password hashes', function (): void {
    LogServer::tool(QueryLogsTool::class, ['channel' => 'single'])
        ->assertSee('client_secret=[REDACTED]&page=2')
        ->assertSee('Bearer [REDACTED]')
        ->assertSee('Hash [REDACTED] stored')
        ->assertDontSee('s3cr3t')
        ->assertDontSee('hunter2')
        ->assertDontSee('eyJhbGci');
});

it('redacts before searching, so secrets cannot be guessed', function (): void {
    expect(toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'search' => 'hunter2']))['entries'])->toBe([]);
});

it('redacts the full entry too', function (): void {
    $id = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'search' => 'Login attempt']))['entries'][0]['id'];

    LogServer::tool(GetLogEntryTool::class, ['channel' => 'single', 'id' => $id])
        ->assertSee('Login attempt')
        ->assertDontSee('hunter2');
});

it('applies custom keys and patterns', function (): void {
    config()->set('log-mcp.redact_keys', ['email']);
    config()->set('log-mcp.redact_patterns', ['/A-\d+/']);

    writeLog($this->logPath(), logLine('2026-11-30 08:00:00', 'info', 'Order A-123', ['email' => 'mario@example.com']));

    LogServer::tool(QueryLogsTool::class, ['channel' => 'single'])
        ->assertDontSee('mario@example.com')
        ->assertDontSee('A-123')
        ->assertSee('Order [REDACTED]');
});
