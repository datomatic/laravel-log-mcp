<?php

declare(strict_types=1);

use Datomatic\LaravelLogMcp\Servers\LogServer;
use Datomatic\LaravelLogMcp\Tools\QueryLogsTool;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

beforeEach(function (): void {
    writeLog(
        $this->logPath(),
        logLine('2026-11-30 08:00:00', 'info', 'User logged in', ['user_id' => 1]),
        logLine('2026-11-30 09:00:00', 'warning', 'Slow query detected'),
        exceptionLine('2026-11-30 10:00:00', 'Illuminate\\\\Database\\\\QueryException', 'SQLSTATE[23000]: Integrity constraint violation'),
        logLine('2026-11-30 11:00:00', 'debug', "Multi-line message\nsecond line"),
        logLine('2026-11-30 12:00:00', 'error', 'Payment failed', ['order' => 'A-10293']),
    );
});

it('returns entries newest first', function (): void {
    $result = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single']));

    expect(collect($result['entries'])->pluck('message')->all())->toBe([
        'Payment failed',
        "Multi-line message\nsecond line",
        'SQLSTATE[23000]: Integrity constraint violation',
        'Slow query detected',
        'User logged in',
    ])->and($result['next_cursor'])->toBeNull();
});

it('parses level, datetime and context', function (): void {
    $entry = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'limit' => 1]))['entries'][0];

    expect($entry)->toMatchArray([
        'datetime' => '2026-11-30 12:00:00',
        'environment' => 'production',
        'level' => 'ERROR',
        'context' => ['order' => 'A-10293'],
    ]);
});

it('parses exceptions and omits the stack trace by default', function (): void {
    $entry = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'exception' => 'QueryException']))['entries'][0];

    expect($entry['exception'])->toMatchArray([
        'class' => QueryException::class,
        'file' => '/app/app/Services/Invoice.php',
        'line' => 42,
    ])->and($entry['context'])->toBe(['userId' => 7])
        ->and($entry['stacktrace_lines'])->toBe(3)
        ->and($entry)->not->toHaveKey('stacktrace');
});

it('includes the first stack trace lines on request', function (): void {
    config()->set('log-mcp.max_stacktrace_lines', 2);

    $entry = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'level' => 'error', 'include_stacktrace' => true, 'search' => 'SQLSTATE']))['entries'][0];

    expect($entry['stacktrace'])->toHaveCount(2)
        ->and($entry['stacktrace'][0])->toStartWith('#0 /app/app/Http/Controllers/InvoicesController.php(25)');
});

it('filters by exact level', function (): void {
    $levels = collect(toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'level' => 'error']))['entries'])->pluck('level')->all();

    expect($levels)->toBe(['ERROR', 'ERROR']);
});

it('filters by minimum level', function (): void {
    $levels = collect(toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'min_level' => 'warning']))['entries'])->pluck('level')->all();

    expect($levels)->toBe(['ERROR', 'ERROR', 'WARNING']);
});

it('filters by time range', function (): void {
    $messages = collect(toolJson(LogServer::tool(QueryLogsTool::class, [
        'channel' => 'single',
        'from' => '2026-11-30 09:00',
        'to' => '2026-11-30 10:30',
    ]))['entries'])->pluck('message')->all();

    expect($messages)->toBe(['SQLSTATE[23000]: Integrity constraint violation', 'Slow query detected']);
});

it('searches text case-insensitively, stack traces included', function (): void {
    $messages = collect(toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'search' => 'invoicescontroller']))['entries'])->pluck('message')->all();

    expect($messages)->toBe(['SQLSTATE[23000]: Integrity constraint violation']);
});

it('paginates with a cursor', function (): void {
    $first = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'limit' => 2]));
    $second = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'limit' => 2, 'cursor' => $first['next_cursor']]));
    $third = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'limit' => 2, 'cursor' => $second['next_cursor']]));

    expect(collect($first['entries'])->pluck('message')->all())->toBe(['Payment failed', "Multi-line message\nsecond line"])
        ->and(collect($second['entries'])->pluck('message')->all())->toBe(['SQLSTATE[23000]: Integrity constraint violation', 'Slow query detected'])
        ->and(collect($third['entries'])->pluck('message')->all())->toBe(['User logged in'])
        ->and($third['next_cursor'])->toBeNull();
});

it('caps the limit', function (): void {
    config()->set('log-mcp.max_limit', 2);

    expect(toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'limit' => 50]))['entries'])->toHaveCount(2);
});

it('truncates long messages', function (): void {
    config()->set('log-mcp.max_message_length', 10);

    $entry = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'limit' => 1]))['entries'][0];

    expect($entry['message'])->toStartWith('Payment fa')->toContain('truncated');
});

it('stops at the byte budget and returns a cursor to continue', function (): void {
    config()->set('log-mcp.max_bytes_scanned', 1);

    $result = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'search' => 'User logged in']));

    expect($result['entries'])->toBe([])
        ->and($result['next_cursor'])->not->toBeNull()
        ->and($result['note'])->toContain('budget');
});

it('resolves a stack to its only readable channel', function (): void {
    $result = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'stack', 'limit' => 1]));

    expect($result['channel'])->toBe('single');
});

it('rejects a stack writing to several files', function (): void {
    LogServer::tool(QueryLogsTool::class, ['channel' => 'everything'])
        ->assertHasErrors(['query one of its channels (single, daily)']);
});

it('rejects a channel that does not write to a file', function (): void {
    LogServer::tool(QueryLogsTool::class, ['channel' => 'slack'])->assertHasErrors(['cannot be read']);
});

it('rejects an unknown channel', function (): void {
    LogServer::tool(QueryLogsTool::class, ['channel' => 'nope'])->assertHasErrors(['is not available']);
});

it('rejects a file outside the channel', function (): void {
    LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'file' => '../../etc/passwd'])
        ->assertHasErrors(['does not belong to channel']);
});

it('rejects an unknown level', function (): void {
    LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'level' => 'fatal'])->assertHasErrors(["Unknown level 'fatal'"]);
});

it('reads across daily files newest first and skips files outside the time range', function (): void {
    writeLog($this->logPath('daily/laravel-2026-11-28.log'), logLine('2026-11-28 10:00:00', 'info', 'Day 28'));
    writeLog($this->logPath('daily/laravel-2026-11-29.log'), logLine('2026-11-29 10:00:00', 'info', 'Day 29'));
    writeLog($this->logPath('daily/laravel-2026-11-30.log'), logLine('2026-11-30 10:00:00', 'info', 'Day 30'));

    $all = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'daily']));
    $ranged = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'daily', 'from' => '2026-11-29', 'to' => '2026-11-29 23:59:59']));
    $paged = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'daily', 'limit' => 1, 'cursor' => 'laravel-2026-11-30.log@0']));

    expect(collect($all['entries'])->pluck('message')->all())->toBe(['Day 30', 'Day 29', 'Day 28'])
        ->and(collect($ranged['entries'])->pluck('message')->all())->toBe(['Day 29'])
        ->and(collect($paged['entries'])->pluck('message')->all())->toBe(['Day 29']);
});

it('reads entries written by the real Laravel logger', function (): void {
    writeLog($this->logPath(), '');

    Log::channel('single')->error('Invoice generation failed', [
        'order_id' => 99,
        'exception' => new RuntimeException('Missing VAT number'),
    ]);

    $entry = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'single', 'limit' => 1, 'include_stacktrace' => true]))['entries'][0];

    expect($entry['message'])->toBe('Invoice generation failed')
        ->and($entry['level'])->toBe('ERROR')
        ->and($entry['context'])->toBe(['order_id' => 99])
        ->and($entry['exception']['class'])->toBe('RuntimeException')
        ->and($entry['exception']['message'])->toBe('Missing VAT number')
        ->and($entry['stacktrace_lines'])->toBeGreaterThan(0);
});

it('reads entries written by the json formatter', function (): void {
    writeLog(
        $this->logPath('json.log'),
        json_encode(['message' => 'Queued job failed', 'context' => ['job' => 'SendInvoice'], 'level' => 400, 'level_name' => 'ERROR', 'channel' => 'production', 'datetime' => '2026-11-30T10:00:00+00:00', 'extra' => []])."\n",
    );

    $entry = toolJson(LogServer::tool(QueryLogsTool::class, ['channel' => 'json']))['entries'][0];

    expect($entry)->toMatchArray([
        'message' => 'Queued job failed',
        'level' => 'ERROR',
        'datetime' => '2026-11-30 10:00:00',
        'context' => ['job' => 'SendInvoice'],
    ]);
});
