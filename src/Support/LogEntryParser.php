<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use const JSON_THROW_ON_ERROR;

use Carbon\CarbonImmutable;
use Datomatic\LaravelLogMcp\Enums\LogLevel;
use Throwable;

use function array_key_exists;
use function array_map;
use function array_values;
use function explode;
use function is_array;
use function is_scalar;
use function is_string;
use function json_decode;
use function preg_match;
use function rtrim;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function strpos;
use function strtoupper;
use function substr;
use function trim;

/**
 * Parses entries written by Monolog's LineFormatter (Laravel's default) and
 * JsonFormatter.
 */
class LogEntryParser
{
    private const string HeaderPattern = '/^\[(?<datetime>\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)\]\s(?<environment>\S+)\.(?<level>[A-Z]+):\s?(?<body>.*)$/s';

    private const string ExceptionPattern = '/^\[object\] \((?<class>[^\s(]+)\(code: (?<code>[^)]*)\): (?<message>.*?) at (?<file>\S+):(?<line>\d+)\)(?=\n\[stacktrace\]|\s*$)(?:\n\[stacktrace\]\n(?<trace>.*))?/s';

    private const int MaxJsonCandidates = 50;

    public function isEntryStart(string $line): bool
    {
        if (str_starts_with($line, '[')) {
            return preg_match(self::HeaderPattern, $line) === 1;
        }

        if (str_starts_with($line, '{"')) {
            return $this->decodeJsonLine($line) !== null;
        }

        return false;
    }

    public function parse(string $text, Cursor $id): LogEntry
    {
        $json = str_starts_with($text, '{"') ? $this->decodeJsonLine($text) : null;

        if ($json !== null) {
            return $this->parseJsonEntry($text, $id, $json);
        }

        if (preg_match(self::HeaderPattern, $text, $header) !== 1) {
            return new LogEntry(
                id: $id,
                text: $text,
                datetime: null,
                environment: null,
                levelName: 'UNKNOWN',
                level: null,
                message: $text,
            );
        }

        [$message, $context, $extra] = $this->splitBody($header['body']);
        [$exception, $stacktrace] = $this->parseException($context['exception'] ?? null);

        return new LogEntry(
            id: $id,
            text: $text,
            datetime: $this->parseDatetime($header['datetime']),
            environment: $header['environment'],
            levelName: $header['level'],
            level: LogLevel::fromName($header['level']),
            message: $message,
            context: $context,
            extra: $extra,
            exception: $exception,
            stacktrace: $stacktrace,
        );
    }

    /**
     * @param  array<array-key, mixed>  $json
     */
    private function parseJsonEntry(string $text, Cursor $id, array $json): LogEntry
    {
        $levelName = strtoupper(is_string($json['level_name'] ?? null) ? $json['level_name'] : 'UNKNOWN');
        $context = is_array($json['context'] ?? null) ? $json['context'] : null;
        [$exception, $stacktrace] = $this->parseException($context['exception'] ?? null);

        return new LogEntry(
            id: $id,
            text: $text,
            datetime: is_string($json['datetime'] ?? null) ? $this->parseDatetime($json['datetime']) : null,
            environment: is_string($json['channel'] ?? null) ? $json['channel'] : null,
            levelName: $levelName,
            level: LogLevel::fromName($levelName),
            message: is_scalar($json['message'] ?? null) ? (string) $json['message'] : '',
            context: $context,
            extra: is_array($json['extra'] ?? null) ? $json['extra'] : null,
            exception: $exception,
            stacktrace: $stacktrace,
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decodeJsonLine(string $line): ?array
    {
        $decoded = $this->decodeJson(rtrim($line));

        if ($decoded === null) {
            return null;
        }

        if (! array_key_exists('message', $decoded)) {
            return null;
        }

        if (! array_key_exists('level_name', $decoded)) {
            return null;
        }

        return $decoded;
    }

    /**
     * Split "message {context} [extra]" as written by the LineFormatter. The
     * context may span several lines when it holds an exception with its
     * stack trace.
     *
     * @return array{
     *     0: string,
     *     1: ?array<array-key, mixed>,
     *     2: ?array<array-key, mixed>,
     * }
     */
    private function splitBody(string $body): array
    {
        $body = rtrim($body);

        $last = $this->splitTrailingJson($body);

        if ($last === null) {
            return [$body, null, null];
        }

        $previous = $this->splitTrailingJson($last[0]);

        if ($previous === null) {
            return [$last[0], $last[1], null];
        }

        return [$previous[0], $previous[1], $last[1]];
    }

    /**
     * Find the JSON value the text ends with, preceded by a space.
     *
     * @return array{
     *     0: string,
     *     1: array<array-key, mixed>,
     * }|null
     */
    private function splitTrailingJson(string $text): ?array
    {
        if (! str_ends_with($text, '}') && ! str_ends_with($text, ']')) {
            return null;
        }

        $position = -1;
        $candidates = 0;

        while ($candidates < self::MaxJsonCandidates) {
            $position = $this->nextJsonStart($text, $position + 1);

            if ($position === null) {
                return null;
            }

            $candidates++;
            $decoded = $this->decodeJson(substr($text, $position + 1));

            if ($decoded !== null) {
                return [substr($text, 0, $position), $decoded];
            }
        }

        return null;
    }

    private function nextJsonStart(string $text, int $from): ?int
    {
        $object = strpos($text, ' {', $from);
        $array = strpos($text, ' [', $from);

        if ($object === false && $array === false) {
            return null;
        }

        if ($object === false) {
            return $array;
        }

        if ($array === false) {
            return $object;
        }

        return min($object, $array);
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private function decodeJson(string $json): ?array
    {
        $escaped = str_replace(["\r", "\n", "\t"], ['\r', '\n', '\t'], $json);

        try {
            $decoded = json_decode($escaped, true, 64, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @return array{
     *     0: ?array{class: string, code: string, message: string, file: ?string, line: ?int},
     *     1: list<string>,
     * }
     */
    private function parseException(mixed $exception): array
    {
        if (is_string($exception) && preg_match(self::ExceptionPattern, $exception, $matches) === 1) {
            return [
                [
                    'class' => $matches['class'],
                    'code' => $matches['code'],
                    'message' => $matches['message'],
                    'file' => $matches['file'],
                    'line' => (int) $matches['line'],
                ],
                $this->traceLines($matches['trace'] ?? ''),
            ];
        }

        if (is_array($exception) && is_string($exception['class'] ?? null)) {
            [$file, $line] = $this->splitFileAndLine($exception['file'] ?? null);

            return [
                [
                    'class' => $exception['class'],
                    'code' => is_scalar($exception['code'] ?? null) ? (string) $exception['code'] : '',
                    'message' => is_scalar($exception['message'] ?? null) ? (string) $exception['message'] : '',
                    'file' => $file,
                    'line' => $line,
                ],
                is_array($exception['trace'] ?? null)
                    ? array_values(array_map(static fn (mixed $frame): string => is_scalar($frame) ? (string) $frame : '', $exception['trace']))
                    : [],
            ];
        }

        return [null, []];
    }

    /**
     * @return list<string>
     */
    private function traceLines(string $trace): array
    {
        $trace = trim($trace);

        if ($trace === '') {
            return [];
        }

        return explode("\n", $trace);
    }

    /**
     * @return array{
     *     0: ?string,
     *     1: ?int,
     * }
     */
    private function splitFileAndLine(mixed $location): array
    {
        if (! is_string($location)) {
            return [null, null];
        }

        if (preg_match('/^(.*):(\d+)$/', $location, $matches) !== 1) {
            return [$location, null];
        }

        return [$matches[1], (int) $matches[2]];
    }

    private function parseDatetime(string $datetime): ?CarbonImmutable
    {
        try {
            return CarbonImmutable::parse($datetime, config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
