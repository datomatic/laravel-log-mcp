<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Tools\Concerns;

use const JSON_INVALID_UTF8_SUBSTITUTE;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

use Carbon\CarbonImmutable;
use Datomatic\LaravelLogMcp\Enums\LogLevel;
use Datomatic\LaravelLogMcp\Support\ChannelRegistry;
use Datomatic\LaravelLogMcp\Support\LogChannel;
use Datomatic\LaravelLogMcp\Support\LogEntry;
use Datomatic\LaravelLogMcp\Support\LogFile;
use Datomatic\LaravelLogMcp\Support\LogFileLocator;
use Datomatic\LaravelLogMcp\Support\LogFilter;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Laravel\Mcp\Response;
use Throwable;

use function array_column;
use function array_filter;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function implode;
use function is_string;
use function json_encode;
use function mb_strlen;
use function mb_substr;
use function strlen;

trait InteractsWithLogs
{
    protected function channels(): ChannelRegistry
    {
        return new ChannelRegistry;
    }

    /**
     * Resolve a channel that can be read. A stack resolves to its only
     * readable child, so the default "stack" channel just works.
     */
    protected function readableChannel(string $name): LogChannel
    {
        $channel = $this->channels()->find($name);

        throw_unless($channel instanceof LogChannel, InvalidArgumentException::class, "Channel '{$name}' is not available. Use describe_logs to list the channels.");

        if ($channel->isReadable()) {
            return $channel;
        }

        if (! $channel->isStack()) {
            throw new InvalidArgumentException("Channel '{$name}' cannot be read: {$channel->unreadableReason}");
        }

        $readableChildren = array_values(array_filter(
            array_map(fn (string $child): ?LogChannel => $this->channels()->find($child), $channel->children),
            static fn (?LogChannel $child): bool => $child instanceof LogChannel && $child->isReadable(),
        ));

        if (count($readableChildren) === 1) {
            return $readableChildren[0];
        }

        throw_if($readableChildren === [], InvalidArgumentException::class, "Stack '{$name}' has no readable channel.");

        $names = implode(', ', array_column($readableChildren, 'name'));

        throw new InvalidArgumentException("Stack '{$name}' writes to several files: query one of its channels ({$names}).");
    }

    /**
     * @return list<LogFile>
     */
    protected function channelFiles(LogChannel $channel, ?string $file = null): array
    {
        $files = (new LogFileLocator)->files($channel);

        if ($file === null) {
            return $files;
        }

        $selected = array_values(array_filter($files, static fn (LogFile $candidate): bool => $candidate->name === $file));

        if ($selected === []) {
            throw new InvalidArgumentException("File '{$file}' does not belong to channel '{$channel->name}'. Use describe_logs with the channel to list its files.");
        }

        return $selected;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function filterFrom(array $validated): LogFilter
    {
        $regex = $validated['regex'] ?? null;

        throw_if(is_string($regex) && config('log-mcp.allow_regex') !== true, InvalidArgumentException::class, 'Regex filtering is disabled on this server. Use "search" instead.');

        throw_if(is_string($regex) && mb_strlen($regex) > (int) config('log-mcp.regex_max_length', 200), InvalidArgumentException::class, 'The regex is too long.');

        return new LogFilter(
            level: $this->levelFrom($validated['level'] ?? null),
            minLevel: $this->levelFrom($validated['min_level'] ?? null),
            from: $this->datetimeFrom($validated['from'] ?? null),
            to: $this->datetimeFrom($validated['to'] ?? null),
            search: $this->nonEmptyString($validated['search'] ?? null),
            regex: is_string($regex) && $regex !== '' ? LogFilter::compileRegex($regex) : null,
            exception: $this->nonEmptyString($validated['exception'] ?? null),
            regexBacktrackLimit: (int) config('log-mcp.regex_backtrack_limit', 100_000),
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function filterRules(): array
    {
        return [
            'file' => ['string'],
            'level' => ['string'],
            'min_level' => ['string'],
            'from' => ['string'],
            'to' => ['string'],
            'search' => ['string', 'max:500'],
            'regex' => ['string'],
            'exception' => ['string', 'max:255'],
            'cursor' => ['string'],
        ];
    }

    /**
     * @return array<string, Type>
     */
    protected function filterSchema(JsonSchema $schema): array
    {
        $levels = implode(', ', array_map(static fn (LogLevel $level): string => $level->value, LogLevel::cases()));
        $regexDescription = config('log-mcp.allow_regex') === true ?
            'Case-insensitive regular expression (PCRE, without delimiters) matched against the whole entry, stack trace included.' :
            'Disabled on this server.';

        return [
            'channel' => $schema->string()
                ->description('Logging channel, as listed by describe_logs. A stack with a single readable channel resolves to it.')
                ->required(),
            'file' => $schema->string()
                ->description('Restrict to one file of the channel (e.g. "laravel-2026-11-30.log"). Omit to read every file, newest first.'),
            'level' => $schema->string()
                ->description("Only entries with exactly this level. One of: {$levels}."),
            'min_level' => $schema->string()
                ->description('Only entries with this level or a more severe one (e.g. "warning" includes error, critical, ...).'),
            'from' => $schema->string()
                ->description('Only entries at or after this date/time (e.g. "2026-11-30 08:00", "-2 hours"). Application timezone.'),
            'to' => $schema->string()
                ->description('Only entries at or before this date/time. Application timezone.'),
            'search' => $schema->string()
                ->description('Case-insensitive text the entry must contain (message, context or stack trace).'),
            'regex' => $schema->string()
                ->description($regexDescription),
            'exception' => $schema->string()
                ->description('Only entries whose exception class contains this text (e.g. "QueryException" or "Illuminate\\Database\\QueryException").'),
            'cursor' => $schema->string()
                ->description('The next_cursor returned by a previous call, to continue with older entries.'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function presentEntry(LogEntry $entry, bool $full = false, bool $withStacktrace = false): array
    {
        $context = $entry->context === null ? null : Arr::except($entry->context, ['exception']);
        $exception = $entry->exception;

        if ($exception !== null && ! $full) {
            $exception['message'] = $this->limit($exception['message'], (int) config('log-mcp.max_message_length', 1000));
        }

        $presented = [
            'id' => (string) $entry->id,
            'datetime' => $entry->datetime?->toDateTimeString() ?? null,
            'environment' => $entry->environment,
            'level' => $entry->levelName,
            'message' => $full ?
                $entry->message :
                $this->limit($entry->message, (int) config('log-mcp.max_message_length', 1000)),
            'exception' => $exception,
            'context' => $full ? $context : $this->limitContext($context),
            'extra' => $entry->extra === [] ? null : $entry->extra,
        ];

        if ($full) {
            $presented['stacktrace'] = $entry->stacktrace;
        }

        if (! $full && $withStacktrace && $entry->stacktrace !== []) {
            $presented['stacktrace'] = array_slice($entry->stacktrace, 0, (int) config('log-mcp.max_stacktrace_lines', 15));
        }

        if (! $full && $entry->stacktrace !== []) {
            $presented['stacktrace_lines'] = count($entry->stacktrace);
        }

        return array_filter($presented, static fn (mixed $value): bool => $value !== null && $value !== []);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function json(array $payload): Response
    {
        return Response::text((string) json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
        ));
    }

    protected function limit(string $text, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return mb_substr($text, 0, $length).'… (truncated, use get_log_entry for the full entry)';
    }

    /**
     * @param  array<array-key, mixed>|null  $context
     * @return array<array-key, mixed>|string|null
     */
    private function limitContext(?array $context): array|string|null
    {
        if ($context === null || $context === []) {
            return null;
        }

        $encoded = (string) json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $maxLength = (int) config('log-mcp.max_context_length', 2000);

        if (strlen($encoded) <= $maxLength) {
            return $context;
        }

        return $this->limit($encoded, $maxLength);
    }

    private function levelFrom(mixed $value): ?LogLevel
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        return LogLevel::fromName($value) ?? throw new InvalidArgumentException("Unknown level '{$value}'.");
    }

    private function datetimeFrom(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, config('app.timezone'));
        } catch (Throwable) {
            throw new InvalidArgumentException("Invalid date/time '{$value}'.");
        }
    }

    private function nonEmptyString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
