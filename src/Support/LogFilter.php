<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use Carbon\CarbonImmutable;
use Datomatic\LaravelLogMcp\Enums\LogLevel;
use Illuminate\Support\Str;
use InvalidArgumentException;

use function ini_get;
use function ini_set;
use function preg_last_error_msg;
use function preg_match;
use function preg_replace;

class LogFilter
{
    public function __construct(
        public ?LogLevel $level = null,
        public ?LogLevel $minLevel = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
        public ?string $search = null,
        public ?string $regex = null,
        public ?string $exception = null,
        public int $regexBacktrackLimit = 100_000,
    ) {}

    /**
     * Wrap a user-supplied pattern (without delimiters) in a case-insensitive
     * regular expression, rejecting it when it does not compile.
     */
    public static function compileRegex(string $pattern): string
    {
        $regex = '/'.preg_replace('#(?<!\\\\)/#', '\/', $pattern).'/i';

        if (@preg_match($regex, '') === false) {
            throw new InvalidArgumentException('Invalid regex: '.preg_last_error_msg().'.');
        }

        return $regex;
    }

    /**
     * Whether the entry is older than "from". Files are written in
     * chronological order, so once this happens the scan can stop.
     */
    public function isBeforeRange(LogEntry $entry): bool
    {
        if (! $this->from instanceof CarbonImmutable) {
            return false;
        }

        if (! $entry->datetime instanceof CarbonImmutable) {
            return false;
        }

        return $entry->datetime->lessThan($this->from);
    }

    public function matches(LogEntry $entry): bool
    {
        if ($this->level instanceof LogLevel && $entry->level !== $this->level) {
            return false;
        }

        if ($this->minLevel instanceof LogLevel && ! $entry->level?->isAtLeast($this->minLevel)) {
            return false;
        }

        if ($this->to instanceof CarbonImmutable && $entry->datetime?->greaterThan($this->to)) {
            return false;
        }

        if ($this->exception !== null && ! Str::contains($entry->exception['class'] ?? '', $this->exception, ignoreCase: true)) {
            return false;
        }

        if ($this->search !== null && ! Str::contains($entry->text, $this->search, ignoreCase: true)) {
            return false;
        }

        if ($this->regex === null) {
            return true;
        }

        return $this->matchesRegex($entry->text);
    }

    private function matchesRegex(string $text): bool
    {
        $previousLimit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', (string) $this->regexBacktrackLimit);

        try {
            $result = preg_match((string) $this->regex, $text);
        } finally {
            ini_set('pcre.backtrack_limit', (string) $previousLimit);
        }

        if ($result === false) {
            throw new InvalidArgumentException('The regex is too expensive to run on these logs ('.preg_last_error_msg().'). Simplify it or use "search".');
        }

        return $result === 1;
    }
}
