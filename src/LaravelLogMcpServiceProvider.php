<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp;

use Datomatic\LaravelLogMcp\Servers\LogServer;
use Datomatic\LaravelMcpSupport\McpEndpoint;
use Illuminate\Support\ServiceProvider;
use Override;

class LaravelLogMcpServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/log-mcp.php', 'log-mcp');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/log-mcp.php' => config_path('log-mcp.php'),
            ], 'log-mcp-config');
        }

        McpEndpoint::defineFallbackGate(config('log-mcp.gate'));

        if (config('log-mcp.register_route') !== true) {
            return;
        }

        McpEndpoint::register(
            (string) config('log-mcp.path', 'log-mcp'),
            LogServer::class,
            (array) config('log-mcp.middleware', []),
            config('log-mcp.gate'),
        );
    }
}
