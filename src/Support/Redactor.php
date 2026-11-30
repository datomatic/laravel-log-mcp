<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use function array_filter;
use function array_map;
use function array_values;
use function implode;
use function is_string;
use function preg_quote;
use function preg_replace;
use function str_replace;

class Redactor
{
    public const string Placeholder = '[REDACTED]';

    private ?string $jsonPattern = null;

    private ?string $queryPattern = null;

    /**
     * @param  list<string>  $keys
     * @param  list<string>  $patterns
     */
    public function __construct(
        array $keys,
        private readonly array $patterns,
    ) {
        if ($keys === []) {
            return;
        }

        $alternation = implode('|', array_map(
            static fn (string $key): string => str_replace('\*', '[A-Za-z0-9_.\-]*', preg_quote($key, '/')),
            $keys,
        ));

        $this->jsonPattern = '/("(?:'.$alternation.')"\s*:\s*)(?:"(?:[^"\\\\]|\\\\.)*"|[^,}\]\s]+)/i';
        $this->queryPattern = '/(?<![A-Za-z0-9_.\-])((?:'.$alternation.')=)[^&\s"\']+/i';
    }

    public static function fromConfig(): self
    {
        return new self(
            self::strings(config('log-mcp.redact_keys', [])),
            self::strings(config('log-mcp.redact_patterns', [])),
        );
    }

    public function redact(string $text): string
    {
        $placeholder = self::Placeholder;

        if ($this->jsonPattern !== null) {
            $text = preg_replace($this->jsonPattern, "\$1\"{$placeholder}\"", $text) ?? $text;
        }

        if ($this->queryPattern !== null) {
            $text = preg_replace($this->queryPattern, "\$1{$placeholder}", $text) ?? $text;
        }

        foreach ($this->patterns as $pattern) {
            $text = preg_replace($pattern, $placeholder, $text) ?? $text;
        }

        return $text;
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return array_values(array_filter((array) $values, is_string(...)));
    }
}
