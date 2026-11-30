<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Support;

use const DIRECTORY_SEPARATOR;

use Carbon\CarbonImmutable;

use function basename;
use function dirname;
use function glob;
use function is_file;
use function pathinfo;
use function preg_match;
use function preg_quote;
use function realpath;
use function str_starts_with;
use function usort;

class LogFileLocator
{
    /**
     * The files written by a channel, newest first. Only regular files
     * inside the channel's directory are returned, so symlinks pointing
     * elsewhere (or to /dev/stdout) are never read.
     *
     * @return list<LogFile>
     */
    public function files(LogChannel $channel): array
    {
        if ($channel->path === null) {
            return [];
        }

        if (! $channel->rotating) {
            $file = $this->makeFile($channel->path, $channel->path, null);

            return $file instanceof LogFile ? [$file] : [];
        }

        return $this->rotatingFiles($channel->path);
    }

    /**
     * @return list<LogFile>
     */
    private function rotatingFiles(string $path): array
    {
        $info = pathinfo($path);
        $extension = isset($info['extension']) ? ".{$info['extension']}" : '';
        $pattern = '/^'.preg_quote($info['filename'], '/').'-(\d{4}-\d{2}-\d{2})'.preg_quote($extension, '/').'$/';

        $files = [];

        foreach (glob(dirname($path).DIRECTORY_SEPARATOR."{$info['filename']}-*{$extension}") ?: [] as $candidate) {
            if (preg_match($pattern, basename($candidate), $matches) !== 1) {
                continue;
            }

            $file = $this->makeFile($candidate, $path, CarbonImmutable::createFromFormat('!Y-m-d', $matches[1]) ?: null);

            if ($file instanceof LogFile) {
                $files[] = $file;
            }
        }

        usort($files, static fn (LogFile $a, LogFile $b): int => $b->name <=> $a->name);

        return $files;
    }

    private function makeFile(string $candidate, string $configuredPath, ?CarbonImmutable $date): ?LogFile
    {
        $realPath = realpath($candidate);
        $directory = realpath(dirname($configuredPath));

        if ($realPath === false || $directory === false) {
            return null;
        }

        if (! str_starts_with($realPath, $directory.DIRECTORY_SEPARATOR)) {
            return null;
        }

        if (! is_file($realPath)) {
            return null;
        }

        return new LogFile(
            name: basename($candidate),
            path: $realPath,
            size: (int) filesize($realPath),
            modifiedAt: CarbonImmutable::createFromTimestamp((int) filemtime($realPath), config('app.timezone')),
            date: $date,
        );
    }
}
