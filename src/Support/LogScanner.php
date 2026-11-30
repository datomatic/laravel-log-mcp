<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use Closure;
use InvalidArgumentException;

use function array_reverse;
use function count;
use function hrtime;
use function implode;
use function rtrim;

/**
 * Walks the entries of a channel's files from the newest to the oldest,
 * within a byte and time budget.
 */
class LogScanner
{
    public function __construct(
        private readonly LogEntryParser $parser,
        private readonly Redactor $redactor,
        private readonly int $maxBytes,
        private readonly float $maxSeconds,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            new LogEntryParser,
            Redactor::fromConfig(),
            (int) config('log-mcp.max_bytes_scanned', 50 * 1024 * 1024),
            (float) config('log-mcp.max_scan_seconds', 5),
        );
    }

    /**
     * Pass every entry matching the filter to $consume, which returns false
     * once it has seen enough.
     *
     * @param  list<LogFile>  $files  newest first
     * @param  Closure(LogEntry): bool  $consume
     */
    public function scan(array $files, LogFilter $filter, Closure $consume, ?Cursor $cursor = null): ScanResult
    {
        $startedAt = hrtime(true);
        $scannedBytes = 0;
        $startIndex = $cursor instanceof Cursor ? $this->indexOf($files, $cursor->file) : 0;

        for ($index = $startIndex, $count = count($files); $index < $count; $index++) {
            $file = $files[$index];

            if ($file->endsBefore($filter->from)) {
                break;
            }

            if ($file->startsAfter($filter->to)) {
                continue;
            }

            $reader = new ReverseLineReader;
            $end = $index === $startIndex ? $cursor?->offset : null;
            $continuation = [];

            foreach ($reader->read($file->path, $end) as $offset => $line) {
                if (! $this->parser->isEntryStart($line)) {
                    $continuation[] = $line;

                    continue;
                }

                $text = $continuation === [] ? $line : $line."\n".implode("\n", array_reverse($continuation));
                $continuation = [];

                $id = new Cursor($file->name, $offset);
                $entry = $this->parser->parse($this->redactor->redact(rtrim($text)), $id);

                if ($filter->isBeforeRange($entry)) {
                    return new ScanResult(ScanResult::ReachedEnd, $scannedBytes + $reader->bytesRead);
                }

                if ($filter->matches($entry) && $consume($entry) === false) {
                    return new ScanResult(ScanResult::StoppedAtLimit, $scannedBytes + $reader->bytesRead, $id);
                }

                if ($this->isOverBudget($scannedBytes + $reader->bytesRead, $startedAt)) {
                    return new ScanResult(ScanResult::StoppedAtBudget, $scannedBytes + $reader->bytesRead, $id);
                }
            }

            $scannedBytes += $reader->bytesRead;
        }

        return new ScanResult(ScanResult::ReachedEnd, $scannedBytes);
    }

    /**
     * @param  list<LogFile>  $files
     */
    private function indexOf(array $files, string $name): int
    {
        foreach ($files as $index => $file) {
            if ($file->name === $name) {
                return $index;
            }
        }

        throw new InvalidArgumentException("The cursor points to '{$name}', which is not a file of this channel.");
    }

    private function isOverBudget(int $scannedBytes, int|float $startedAt): bool
    {
        if ($scannedBytes > $this->maxBytes) {
            return true;
        }

        return (hrtime(true) - $startedAt) / 1e9 > $this->maxSeconds;
    }
}
