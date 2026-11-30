<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Tools;

use Datomatic\LaravelLogMcp\Support\Cursor;
use Datomatic\LaravelLogMcp\Support\EntryReader;
use Datomatic\LaravelLogMcp\Support\LogEntryParser;
use Datomatic\LaravelLogMcp\Support\Redactor;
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

#[Description('Read one log entry in full: complete message, context, extra and the whole stack trace. Pass the channel and the entry id returned by query_logs or summarize_logs.')]
class GetLogEntryTool extends Tool
{
    use InteractsWithLogs;

    protected string $name = 'get_log_entry';

    public function handle(Request $request): Response
    {
        return AuditLog::record('log-mcp', $this->name, $request, fn (): Response => $this->get($request));
    }

    /**
     * @return array<string, Type>
     */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'channel' => $schema->string()
                ->description('Channel the entry belongs to.')
                ->required(),
            'id' => $schema->string()
                ->description('Entry id, as returned by query_logs (e.g. "laravel-2026-11-30.log@10342").')
                ->required(),
        ];
    }

    private function get(Request $request): Response
    {
        $validated = $request->validate([
            'channel' => ['required', 'string'],
            'id' => ['required', 'string'],
        ]);

        try {
            $channel = $this->readableChannel($validated['channel']);
            $id = Cursor::fromString($validated['id']);
            [$file] = $this->channelFiles($channel, $id->file);
        } catch (InvalidArgumentException $invalidArgumentException) {
            return Response::error($invalidArgumentException->getMessage());
        }

        $parser = new LogEntryParser;
        $text = (new EntryReader($parser))->read($file, $id->offset, (int) config('log-mcp.max_entry_length', 100_000));

        if ($text === null) {
            return Response::error("No log entry starts at '{$validated['id']}'. Use an id returned by query_logs.");
        }

        $entry = $parser->parse(Redactor::fromConfig()->redact($text), $id);

        return $this->json([
            'channel' => $channel->name,
            ...$this->presentEntry($entry, full: true),
        ]);
    }
}
