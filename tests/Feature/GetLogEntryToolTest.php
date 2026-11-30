<?php

declare(strict_types=1);

use Datomatic\LaravelLogMcp\Servers\LogServer;
use Datomatic\LaravelLogMcp\Tools\GetLogEntryTool;
use Datomatic\LaravelLogMcp\Tools\QueryLogsTool;

beforeEach(function (): void {
    writeLog(
        $this->logPath(),
        logLine('2026-11-30 09:00:00', 'info', 'Before'),
        exceptionLine('2026-11-30 10:00:00', 'RuntimeException', 'Missing VAT number'),
        logLine('2026-11-30 11:00:00', 'info', 'After'),
    );
});

it('returns the full entry with its stack trace', function (): void {
    config()->set('log-mcp.max_stacktrace_lines', 1);
    config()->set('log-mcp.max_message_length', 5);

    $id = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'exception' => 'RuntimeException']))['entries'][0]['id'];

    $entry = toolJson(LogServer::tool(GetLogEntryTool::class, ['channel' => 'single', 'id' => $id]));

    expect($entry)->toMatchArray([
        'id' => $id,
        'message' => 'Missing VAT number',
        'context' => ['userId' => 7],
    ])->and($entry['exception']['class'])->toBe('RuntimeException')
        ->and($entry['stacktrace'])->toHaveCount(3);
});

it('rejects an id that is not the start of an entry', function (): void {
    LogServer::tool(GetLogEntryTool::class, ['channel' => 'single', 'id' => 'laravel.log@5'])
        ->assertHasErrors(['No log entry starts at']);
});

it('rejects an id past the end of the file', function (): void {
    LogServer::tool(GetLogEntryTool::class, ['channel' => 'single', 'id' => 'laravel.log@999999'])
        ->assertHasErrors(['No log entry starts at']);
});

it('rejects an id pointing to a file of another channel', function (): void {
    writeLog($this->logPath('payments.log'), logLine('2026-11-30 09:00:00', 'info', 'Paid'));

    LogServer::tool(GetLogEntryTool::class, ['channel' => 'single', 'id' => 'payments.log@0'])
        ->assertHasErrors(['does not belong to channel']);
});

it('rejects a malformed id', function (): void {
    LogServer::tool(GetLogEntryTool::class, ['channel' => 'single', 'id' => 'laravel.log'])
        ->assertHasErrors(['Invalid id or cursor']);
});
