<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Tools;

use Datomatic\LaravelLogMcp\Support\LogChannel;
use Datomatic\LaravelLogMcp\Support\LogFile;
use Datomatic\LaravelLogMcp\Support\LogFileLocator;
use Datomatic\LaravelLogMcp\Tools\Concerns\InteractsWithLogs;
use Datomatic\LaravelMcpSupport\AuditLog;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Override;

use function array_filter;
use function array_map;
use function array_slice;
use function array_sum;
use function array_values;
use function count;

#[Description('List the logging channels configured in the application (driver, minimum level, whether they can be read, the channels a stack writes to). With a channel argument also lists its log files, newest first, with their size. Use this before query_logs to pick a channel.')]
class DescribeLogsTool extends Tool
{
    use InteractsWithLogs;

    private const int MaxFilesListed = 100;

    protected string $name = 'describe_logs';

    public function handle(Request $request): Response
    {
        return AuditLog::record('log-mcp', $this->name, $request, fn (): Response => $this->describe($request));
    }

    /**
     * @return array<string, Type>
     */
    #[Override]
    public function schema(JsonSchema $schema): array
    {
        return [
            'channel' => $schema->string()
                ->description('Channel to describe in detail, with its files. Omit for the list of channels.'),
        ];
    }

    private function describe(Request $request): Response
    {
        $validated = $request->validate([
            'channel' => ['string'],
        ]);

        if (! isset($validated['channel'])) {
            return $this->json([
                'default_channel' => config('logging.default'),
                'channels' => array_values(array_map(
                    fn (LogChannel $channel): array => $this->describeChannel($channel),
                    $this->channels()->all(),
                )),
            ]);
        }

        $channel = $this->channels()->find($validated['channel']);

        if (! $channel instanceof LogChannel) {
            return Response::error("Channel '{$validated['channel']}' is not available.");
        }

        $files = (new LogFileLocator)->files($channel);

        return $this->json([
            ...$this->describeChannel($channel, $files),
            'files' => array_map(
                static fn (LogFile $file): array => $file->toArray(),
                array_slice($files, 0, self::MaxFilesListed),
            ),
        ]);
    }

    /**
     * @param  list<LogFile>|null  $files
     * @return array<string, mixed>
     */
    private function describeChannel(LogChannel $channel, ?array $files = null): array
    {
        $files ??= (new LogFileLocator)->files($channel);

        return array_filter([
            'name' => $channel->name,
            'driver' => $channel->driver,
            'level' => $channel->level,
            'description' => $channel->description,
            'readable' => $channel->isReadable(),
            'reason' => $channel->unreadableReason,
            'children' => $channel->children,
            'file_count' => $channel->isReadable() ? count($files) : null,
            'total_size_bytes' => $channel->isReadable() ? array_sum(array_map(static fn (LogFile $file): int => $file->size, $files)) : null,
            'latest_file' => $files[0]->name ?? null,
        ], static fn (mixed $value): bool => $value !== null && $value !== []);
    }
}
