<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

class ScanResult
{
    public const string StoppedAtLimit = 'limit';

    public const string StoppedAtBudget = 'budget';

    public const string ReachedEnd = 'end';

    public function __construct(
        public string $stoppedBy,
        public int $scannedBytes,
        public ?Cursor $nextCursor = null,
    ) {}

    /**
     * @return array{
     *     next_cursor: ?string,
     *     scanned_bytes: int,
     *     note?: string,
     * }
     */
    public function toArray(): array
    {
        $result = [
            'next_cursor' => $this->nextCursor instanceof Cursor ? (string) $this->nextCursor : null,
            'scanned_bytes' => $this->scannedBytes,
        ];

        if ($this->stoppedBy === self::StoppedAtBudget) {
            $result['note'] = 'The scan stopped at its size/time budget before reaching the end of the logs. Pass next_cursor to continue.';
        }

        return $result;
    }
}
