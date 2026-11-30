<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Tests;

use Datomatic\LaravelLogMcp\LaravelLogMcpServiceProvider;
use Datomatic\LaravelMcpSupport\LaravelMcpSupportServiceProvider;
use Illuminate\Filesystem\Filesystem;
use Laravel\Mcp\Server\McpServiceProvider;
use Monolog\Handler\StreamHandler;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected string $logDirectory;

    protected function setUp(): void
    {
        $this->logDirectory = sys_get_temp_dir().'/log-mcp-tests-'.bin2hex(random_bytes(6));

        parent::setUp();

        mkdir($this->logDirectory, 0777, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->logDirectory);

        parent::tearDown();
    }

    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            McpServiceProvider::class,
            LaravelMcpSupportServiceProvider::class,
            LaravelLogMcpServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.timezone', 'UTC');
        $app['config']->set('logging.default', 'stack');
        $app['config']->set('logging.channels', [
            'stack' => ['driver' => 'stack', 'channels' => ['single', 'slack']],
            'everything' => ['driver' => 'stack', 'channels' => ['single', 'daily']],
            'single' => ['driver' => 'single', 'path' => "{$this->logDirectory}/laravel.log", 'level' => 'debug'],
            'daily' => ['driver' => 'daily', 'path' => "{$this->logDirectory}/daily/laravel.log", 'level' => 'debug', 'days' => 14],
            'payments' => ['driver' => 'single', 'path' => "{$this->logDirectory}/payments.log"],
            'slack' => ['driver' => 'slack', 'url' => 'https://hooks.slack.test', 'level' => 'critical'],
            'stderr' => ['driver' => 'monolog', 'handler' => StreamHandler::class, 'with' => ['stream' => 'php://stderr']],
            'json' => ['driver' => 'monolog', 'handler' => StreamHandler::class, 'with' => ['stream' => "{$this->logDirectory}/json.log"]],
        ]);
    }

    protected function logPath(string $name = 'laravel.log'): string
    {
        return "{$this->logDirectory}/{$name}";
    }
}
