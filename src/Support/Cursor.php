<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use InvalidArgumentException;
use Stringable;

use function ctype_digit;
use function strrpos;
use function substr;

/**
 * A position inside a log file: "{file}@{byte offset}". Used both as the id
 * of an entry (the offset where it starts) and as a pagination cursor
 * (continue with the entries before that offset).
 */
class Cursor implements Stringable
{
    public function __construct(
        public string $file,
        public int $offset,
    ) {}

    public static function fromString(string $value): self
    {
        $separator = strrpos($value, '@');

        throw_if($separator === false, InvalidArgumentException::class, "Invalid id or cursor '{$value}'.");

        $file = substr($value, 0, $separator);
        $offset = substr($value, $separator + 1);

        throw_if($file === '' || ! ctype_digit($offset), InvalidArgumentException::class, "Invalid id or cursor '{$value}'.");

        return new self($file, (int) $offset);
    }

    public function __toString(): string
    {
        return "{$this->file}@{$this->offset}";
    }
}
