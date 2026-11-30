<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

class LogChannel
{
    /**
     * @param  list<string>  $children
     */
    public function __construct(
        public string $name,
        public string $driver,
        public ?string $level = null,
        public ?string $path = null,
        public bool $rotating = false,
        public ?string $unreadableReason = null,
        public array $children = [],
        public ?string $description = null,
    ) {}

    public function isReadable(): bool
    {
        return $this->path !== null;
    }

    public function isStack(): bool
    {
        return $this->driver === 'stack';
    }
}
