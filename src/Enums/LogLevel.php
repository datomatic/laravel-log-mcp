<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Enums;

use function strtolower;

enum LogLevel: string
{
    case Debug = 'debug';
    case Info = 'info';
    case Notice = 'notice';
    case Warning = 'warning';
    case Error = 'error';
    case Critical = 'critical';
    case Alert = 'alert';
    case Emergency = 'emergency';

    public static function fromName(string $name): ?self
    {
        return self::tryFrom(strtolower($name));
    }

    public function severity(): int
    {
        return match ($this) {
            self::Debug => 100,
            self::Info => 200,
            self::Notice => 250,
            self::Warning => 300,
            self::Error => 400,
            self::Critical => 500,
            self::Alert => 550,
            self::Emergency => 600,
        };
    }

    public function isAtLeast(self $level): bool
    {
        return $this->severity() >= $level->severity();
    }
}
