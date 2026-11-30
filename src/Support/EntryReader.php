<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use function fclose;
use function fgets;
use function fopen;
use function fread;
use function fseek;
use function implode;
use function rtrim;
use function strlen;

/**
 * Reads the single entry starting at a byte offset.
 */
class EntryReader
{
    public function __construct(
        private readonly LogEntryParser $parser,
    ) {}

    /**
     * The raw text of the entry starting at "offset", or null when no entry
     * starts there. Capped at "maxLength" bytes.
     */
    public function read(LogFile $file, int $offset, int $maxLength): ?string
    {
        if ($offset >= $file->size) {
            return null;
        }

        $handle = fopen($file->path, 'rb');

        if ($handle === false) {
            return null;
        }

        try {
            if (! $this->isLineStart($handle, $offset)) {
                return null;
            }

            fseek($handle, $offset);

            $header = fgets($handle);

            if ($header === false || ! $this->parser->isEntryStart(rtrim($header, "\r\n"))) {
                return null;
            }

            $lines = [rtrim($header, "\r\n")];
            $length = strlen($header);

            while ($length < $maxLength && ($line = fgets($handle)) !== false) {
                $line = rtrim($line, "\r\n");

                if ($this->parser->isEntryStart($line)) {
                    break;
                }

                $lines[] = $line;
                $length += strlen($line) + 1;
            }

            return rtrim(implode("\n", $lines));
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function isLineStart($handle, int $offset): bool
    {
        if ($offset === 0) {
            return true;
        }

        fseek($handle, $offset - 1);

        return fread($handle, 1) === "\n";
    }
}
