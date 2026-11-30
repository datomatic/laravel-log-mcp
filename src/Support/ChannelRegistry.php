<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use Illuminate\Support\Str;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Handler\StreamHandler;

use function array_filter;
use function array_values;
use function is_a;
use function is_array;
use function is_string;
use function str_contains;

class ChannelRegistry
{
    /**
     * Every allowed channel from config/logging.php, keyed by name.
     *
     * @return array<string, LogChannel>
     */
    public function all(): array
    {
        $channels = [];

        foreach ((array) config('logging.channels', []) as $name => $config) {
            if (! is_string($name)) {
                continue;
            }

            if (! is_array($config)) {
                continue;
            }

            if (! $this->isAllowed($name)) {
                continue;
            }

            $channels[$name] = $this->makeChannel($name, $config);
        }

        return $channels;
    }

    public function find(string $name): ?LogChannel
    {
        return $this->all()[$name] ?? null;
    }

    public function isAllowed(string $name): bool
    {
        $auditChannel = config('log-mcp.audit_log.channel');

        if (is_string($auditChannel) && $auditChannel === $name) {
            return false;
        }

        if (Str::is((array) config('log-mcp.denied_channels', []), $name)) {
            return false;
        }

        $allowed = config('log-mcp.allowed_channels');

        if ($allowed === null) {
            return true;
        }

        return Str::is((array) $allowed, $name);
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function makeChannel(string $name, array $config): LogChannel
    {
        $driver = is_string($config['driver'] ?? null) ? $config['driver'] : 'custom';
        $level = is_string($config['level'] ?? null) ? $config['level'] : null;
        $description = config("log-mcp.channel_descriptions.{$name}");
        $description = is_string($description) ? $description : null;

        return match ($driver) {
            'single' => $this->fileChannel($name, $driver, $level, $config['path'] ?? null, false, $description),
            'daily' => $this->fileChannel($name, $driver, $level, $config['path'] ?? null, true, $description),
            'monolog' => $this->monologChannel($name, $level, $config, $description),
            'stack' => new LogChannel(
                name: $name,
                driver: $driver,
                level: $level,
                unreadableReason: 'A stack writes to the channels listed in "children": query one of those.',
                children: $this->stackChildren($config),
                description: $description,
            ),
            default => new LogChannel(
                name: $name,
                driver: $driver,
                level: $level,
                unreadableReason: "The '{$driver}' driver does not write to a local file.",
                description: $description,
            ),
        };
    }

    private function fileChannel(string $name, string $driver, ?string $level, mixed $path, bool $rotating, ?string $description): LogChannel
    {
        if (! is_string($path) || $path === '' || str_contains($path, '://')) {
            return new LogChannel(
                name: $name,
                driver: $driver,
                level: $level,
                unreadableReason: 'The channel has no local file path.',
                description: $description,
            );
        }

        return new LogChannel(
            name: $name,
            driver: $driver,
            level: $level,
            path: $path,
            rotating: $rotating,
            description: $description,
        );
    }

    /**
     * @param  array<array-key, mixed>  $config
     */
    private function monologChannel(string $name, ?string $level, array $config, ?string $description): LogChannel
    {
        $handler = $config['handler'] ?? null;
        $with = $config['handler_with'] ?? $config['with'] ?? [];
        $with = is_array($with) ? $with : [];

        if (is_string($handler) && is_a($handler, RotatingFileHandler::class, true)) {
            return $this->fileChannel($name, 'monolog', $level, $with['filename'] ?? null, true, $description);
        }

        if (is_string($handler) && is_a($handler, StreamHandler::class, true)) {
            return $this->fileChannel($name, 'monolog', $level, $with['stream'] ?? null, false, $description);
        }

        return new LogChannel(
            name: $name,
            driver: 'monolog',
            level: $level,
            unreadableReason: 'The monolog handler does not write to a local file.',
            description: $description,
        );
    }

    /**
     * @param  array<array-key, mixed>  $config
     * @return list<string>
     */
    private function stackChildren(array $config): array
    {
        $children = (array) ($config['channels'] ?? []);

        return array_values(array_filter(
            $children,
            fn (mixed $child): bool => is_string($child) && $this->isAllowed($child),
        ));
    }
}
