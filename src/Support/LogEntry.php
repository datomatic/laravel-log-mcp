<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use Carbon\CarbonImmutable;
use Datomatic\LaravelLogMcp\Enums\LogLevel;

class LogEntry
{
    /**
     * @param  array<array-key, mixed>|null  $context
     * @param  array<array-key, mixed>|null  $extra
     * @param  array{
     *     class: string,
     *     code: string,
     *     message: string,
     *     file: ?string,
     *     line: ?int,
     * }|null  $exception
     * @param  list<string>  $stacktrace
     */
    public function __construct(
        public Cursor $id,
        public string $text,
        public ?CarbonImmutable $datetime,
        public ?string $environment,
        public string $levelName,
        public ?LogLevel $level,
        public string $message,
        public ?array $context = null,
        public ?array $extra = null,
        public ?array $exception = null,
        public array $stacktrace = [],
    ) {}
}
