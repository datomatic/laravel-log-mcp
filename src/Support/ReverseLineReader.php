<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use Generator;

use function array_shift;
use function count;
use function explode;
use function fclose;
use function filesize;
use function fopen;
use function fread;
use function fseek;
use function min;
use function rtrim;
use function strlen;

/**
 * Reads a file backwards in chunks, so the newest lines of a huge log are
 * reached without loading the whole file in memory.
 */
class ReverseLineReader
{
    private const int ChunkSize = 65_536;

    public int $bytesRead = 0;

    /**
     * Lines before the "end" byte offset (the whole file by default), last
     * first, keyed by the offset where each line starts.
     *
     * @return Generator<int, string>
     */
    public function read(string $path, ?int $end = null): Generator
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return;
        }

        try {
            $size = (int) filesize($path);
            $position = $end === null ? $size : min($end, $size);
            $buffer = '';

            while ($position > 0) {
                $length = min(self::ChunkSize, $position);
                $position -= $length;

                fseek($handle, $position);
                $buffer = fread($handle, $length).$buffer;
                $this->bytesRead += $length;

                $lines = explode("\n", $buffer);
                $buffer = array_shift($lines);

                $starts = [];
                $offset = $position + strlen($buffer) + 1;

                foreach ($lines as $line) {
                    $starts[] = $offset;
                    $offset += strlen($line) + 1;
                }

                for ($index = count($lines) - 1; $index >= 0; $index--) {
                    yield $starts[$index] => rtrim($lines[$index], "\r");
                }
            }

            yield 0 => rtrim($buffer, "\r");
        } finally {
            fclose($handle);
        }
    }
}
