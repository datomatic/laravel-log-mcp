<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Tools;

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

use function count;
use function is_string;
use function min;

#[Description('Read log entries of a channel, newest first. Filter by level, minimum level, time range, text, regex or exception class. Long messages and context are truncated and stack traces omitted unless include_stacktrace is set: use get_log_entry with an entry id for the full entry. When next_cursor is not null, pass it back as cursor to read older entries.')]
class QueryLogsTool extends Tool
{
    use InteractsWithLogs;

    protected string $name = 'query_logs';

    public function handle(Request $request): Response
    {
        return AuditLog::record('log-mcp', $this->name, $request, fn (): Response => $this->query($request));
    }

    /**
     * @return array<string, Type>
     */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            ...$this->filterSchema($schema),
            'limit' => $schema->integer()
                ->description('Maximum entries to return (default '.config('log-mcp.default_limit', 20).', max '.config('log-mcp.max_limit', 100).').'),
            'include_stacktrace' => $schema->boolean()
                ->description('Include the first '.config('log-mcp.max_stacktrace_lines', 15).' stack trace lines of each entry.'),
        ];
    }

    private function query(Request $request): Response
    {
        $validated = $request->validate([
            'channel' => ['required', 'string'],
            ...$this->filterRules(),
            'limit' => ['integer', 'min:1'],
            'include_stacktrace' => ['boolean'],
        ]);

        try {
            $channel = $this->readableChannel($validated['channel']);
            $files = $this->channelFiles($channel, $validated['file'] ?? null);
            $filter = $this->filterFrom($validated);
            $cursor = is_string($validated['cursor'] ?? null) ? Cursor::fromString($validated['cursor']) : null;

            $limit = min(
                (int) ($validated['limit'] ?? config('log-mcp.default_limit', 20)),
                (int) config('log-mcp.max_limit', 100),
            );
            $withStacktrace = (bool) ($validated['include_stacktrace'] ?? false);
            $entries = [];

            $result = LogScanner::fromConfig()->scan(
                $files,
                $filter,
                function (LogEntry $entry) use (&$entries, $limit, $withStacktrace): bool {
                    $entries[] = $this->presentEntry($entry, withStacktrace: $withStacktrace);

                    return count($entries) < $limit;
                },
                $cursor,
            );
        } catch (InvalidArgumentException $invalidArgumentException) {
            return Response::error($invalidArgumentException->getMessage());
        }

        return $this->json([
            'channel' => $channel->name,
            'entries' => $entries,
            ...$result->toArray(),
        ]);
    }
}
