<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use Carbon\CarbonImmutable;

class LogFile
{
    public function __construct(
        public string $name,
        public string $path,
        public int $size,
        public CarbonImmutable $modifiedAt,
        public ?CarbonImmutable $date = null,
    ) {}

    public function endsBefore(?CarbonImmutable $moment): bool
    {
        if (! $this->date instanceof CarbonImmutable || ! $moment instanceof CarbonImmutable) {
            return false;
        }

        return $this->date->endOfDay()->lessThan($moment);
    }

    public function startsAfter(?CarbonImmutable $moment): bool
    {
        if (! $this->date instanceof CarbonImmutable || ! $moment instanceof CarbonImmutable) {
            return false;
        }

        return $this->date->startOfDay()->greaterThan($moment);
    }

    /**
     * @return array{
     *     name: string,
     *     size_bytes: int,
     *     modified_at: string,
     * }
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'size_bytes' => $this->size,
            'modified_at' => $this->modifiedAt->toDateTimeString(),
        ];
    }
}
