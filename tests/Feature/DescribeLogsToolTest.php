<?php

declare(strict_types=1);

use Datomatic\LaravelLogMcp\Servers\LogServer;
use Datomatic\LaravelLogMcp\Tools\DescribeLogsTool;

it('lists the configured channels with their readability', function (): void {
    writeLog($this->logPath(), logLine('2026-11-30 10:00:00', 'info', 'Hello'));

    $channels = collect(toolJson(LogServer::tool(DescribeLogsTool::class))['channels'])->keyBy('name');

    expect($channels['single'])->toMatchArray(['driver' => 'single', 'readable' => true, 'file_count' => 1, 'latest_file' => 'laravel.log'])
        ->and($channels['stack'])->toMatchArray(['readable' => false, 'children' => ['single', 'slack']])
        ->and($channels['slack'])->toMatchArray(['readable' => false])
        ->and($channels['stderr'])->toMatchArray(['readable' => false])
        ->and($channels['json'])->toMatchArray(['readable' => true]);
});

it('returns the default channel', function (): void {
    expect(toolJson(LogServer::tool(DescribeLogsTool::class))['default_channel'])->toBe('stack');
});

it('lists the files of a daily channel newest first', function (): void {
    writeLog($this->logPath('daily/laravel-2026-11-28.log'), logLine('2026-11-28 10:00:00', 'info', 'Old'));
    writeLog($this->logPath('daily/laravel-2026-11-30.log'), logLine('2026-11-30 10:00:00', 'info', 'New'));
    writeLog($this->logPath('daily/other-2026-11-30.log'), logLine('2026-11-30 10:00:00', 'info', 'Other'));

    $description = toolJson(LogServer::tool(DescribeLogsTool::class, ['channel' => 'daily']));

    expect(collect($description['files'])->pluck('name')->all())->toBe(['laravel-2026-11-30.log', 'laravel-2026-11-28.log']);
});

it('hides denied channels', function (): void {
    config()->set('log-mcp.denied_channels', ['pay*']);

    LogServer::tool(DescribeLogsTool::class)->assertDontSee('payments');
    LogServer::tool(DescribeLogsTool::class, ['channel' => 'payments'])->assertHasErrors(['is not available']);
});

it('only exposes allowed channels when an allowlist is set', function (): void {
    config()->set('log-mcp.allowed_channels', ['single']);

    $channels = collect(toolJson(LogServer::tool(DescribeLogsTool::class))['channels'])->pluck('name')->all();

    expect($channels)->toBe(['single']);
});

it('hides the audit log channel', function (): void {
    config()->set('log-mcp.audit_log.channel', 'payments');

    LogServer::tool(DescribeLogsTool::class)->assertDontSee('payments');
});

it('includes the configured channel description', function (): void {
    config()->set('log-mcp.channel_descriptions.payments', 'Payment provider webhooks.');

    LogServer::tool(DescribeLogsTool::class)->assertSee('Payment provider webhooks.');
});
