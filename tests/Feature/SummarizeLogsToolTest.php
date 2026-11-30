<?php

declare(strict_types=1);

use Datomatic\LaravelLogMcp\Servers\LogServer;
use Datomatic\LaravelLogMcp\Tools\SummarizeLogsTool;

beforeEach(function (): void {
    writeLog(
        $this->logPath(),
        logLine('2026-11-30 08:10:00', 'info', 'User 1 logged in'),
        exceptionLine('2026-11-30 08:20:00', 'RuntimeException', 'Order 100 has no VAT number'),
        exceptionLine('2026-11-30 09:30:00', 'RuntimeException', 'Order 205 has no VAT number'),
        logLine('2026-11-30 09:40:00', 'error', "Payment 'abc' failed"),
        exceptionLine('2026-11-30 09:50:00', 'RuntimeException', 'Order 333 has no VAT number'),
    );
});

it('counts entries per level and per hour', function (): void {
    $summary = toolJson(LogServer::tool(SummarizeLogsTool::class, ['channel' => 'single']));

    expect($summary['total'])->toBe(5)
        ->and($summary['levels'])->toBe(['ERROR' => 4, 'INFO' => 1])
        ->and($summary['timeline'])->toBe(['2026-11-30 08:00' => 2, '2026-11-30 09:00' => 3]);
});

it('groups the most frequent errors by normalized message', function (): void {
    $top = toolJson(LogServer::tool(SummarizeLogsTool::class, ['channel' => 'single', 'min_level' => 'error']))['top'];

    expect($top[0])->toMatchArray([
        'level' => 'ERROR',
        'exception' => 'RuntimeException',
        'message' => 'Order {n} has no VAT number',
        'count' => 3,
        'first_seen' => '2026-11-30 08:20:00',
        'last_seen' => '2026-11-30 09:50:00',
    ])->and($top[1])->toMatchArray([
        'message' => "Payment '{str}' failed",
        'count' => 1,
    ]);
});

it('buckets per day', function (): void {
    expect(toolJson(LogServer::tool(SummarizeLogsTool::class, ['channel' => 'single', 'period' => 'day']))['timeline'])
        ->toBe(['2026-11-30' => 5]);
});
