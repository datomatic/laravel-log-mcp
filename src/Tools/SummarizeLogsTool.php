<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Tools;

use Carbon\CarbonImmutable;
use Datomatic\LaravelLogMcp\Support\Cursor;
use Datomatic\LaravelLogMcp\Support\LogEntry;
use Datomatic\LaravelLogMcp\Support\LogScanner;
use Datomatic\LaravelLogMcp\Tools\Concerns\InteractsWithLogs;
use Datomatic\LaravelMcpSupport\AuditLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use InvalidArgumentException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Override;

use function array_slice;
use function array_values;
use function is_string;
use function ksort;
use function md5;
use function min;
use function preg_replace;
use function uasort;

#[Description('Aggregate log entries of a channel: totals per level, counts per hour or day, and the most frequent errors grouped by exception class and normalized message (numbers, ids and quoted values replaced by placeholders). Accepts the same filters as query_logs. Use it to answer "what went wrong today?" before reading single entries.')]
class SummarizeLogsTool extends Tool
{
    use InteractsWithLogs;

    private const int MaxTop = 50;

    protected string $name = 'summarize_logs';

    public function handle(Request $request): Response
    {
        return AuditLog::record('log-mcp', $this->name, $request, fn (): Response => $this->summarize($request));
    }

    /**
     * @return array<string, Type>
     */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->filterSchema($schema),
            'period' => $schema->string()
                ->description('Bucket for the timeline: "hour" (default) or "day".'),
            'top' => $schema->integer()
                ->description('How many of the most frequent messages to return (default 10, max '.self::MaxTop.').'),
        ];
    }

    private function summarize(Request $request): Response
    {
        $validated = $request->validate([
            'channel' => ['required', 'string'],
            ...$this->filterRules(),
            'period' => ['string', 'in:hour,day'],
            'top' => ['integer', 'min:1'],
        ]);

        $periodFormat = ($validated['period'] ?? 'hour') === 'day' ? 'Y-m-d' : 'Y-m-d H:00';
        $top = min((int) ($validated['top'] ?? 10), self::MaxTop);

        $total = 0;
        $levels = [];
        $timeline = [];
        $groups = [];

        try {
            $channel = $this->readableChannel($validated['channel']);
            $files = $this->channelFiles($channel, $validated['file'] ?? null);
            $filter = $this->filterFrom($validated);
            $cursor = is_string($validated['cursor'] ?? null) ? Cursor::fromString($validated['cursor']) : null;

            $result = LogScanner::fromConfig()->scan(
                $files,
                $filter,
                function (LogEntry $entry) use (&$total, &$levels, &$timeline, &$groups, $periodFormat): bool {
                    $total++;
                    $levels[$entry->levelName] = ($levels[$entry->levelName] ?? 0) + 1;

                    if ($entry->datetime instanceof CarbonImmutable) {
                        $period = $entry->datetime->format($periodFormat);
                        $timeline[$period] = ($timeline[$period] ?? 0) + 1;
                    }

                    $this->group($groups, $entry);

                    return true;
                },
                $cursor,
            );
        } catch (InvalidArgumentException $invalidArgumentException) {
            return Response::error($invalidArgumentException->getMessage());
        }

        ksort($timeline);
        uasort($groups, static fn (array $a, array $b): int => $b['count'] <=> $a['count']);

        return $this->json([
            'channel' => $channel->name,
            'total' => $total,
            'levels' => $levels,
            'timeline' => $timeline,
            'top' => array_values(array_slice($groups, 0, $top)),
            ...$result->toArray(),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $groups
     */
    private function group(array &$groups, LogEntry $entry): void
    {
        $exceptionClass = $entry->exception['class'] ?? null;
        $message = $this->normalize($entry->exception['message'] ?? $entry->message);
        $key = md5("{$entry->levelName}|{$exceptionClass}|{$message}");
        $datetime = $entry->datetime?->toDateTimeString();

        if (isset($groups[$key])) {
            $groups[$key]['count']++;
            $groups[$key]['first_seen'] = $datetime ?? $groups[$key]['first_seen'];

            return;
        }

        $groups[$key] = [
            'level' => $entry->levelName,
            'exception' => $exceptionClass,
            'message' => $this->limit($message, 300),
            'count' => 1,
            'first_seen' => $datetime,
            'last_seen' => $datetime,
            'sample_id' => (string) $entry->id,
        ];
    }

    /**
     * Replace the variable parts of a message so that occurrences of the
     * same error end up in the same group.
     */
    private function normalize(string $message): string
    {
        return (string) preg_replace(
            [
                '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i',
                '/\b[0-9a-f]{16,}\b/i',
                '/"[^"\n]*"/',
                "/'[^'\n]*'/",
                '/\d+(?:\.\d+)?/',
            ],
            ['{uuid}', '{hex}', '"{str}"', "'{str}'", '{n}'],
            $message,
        );
    }
}
