<?php

declare(strict_types=1);

namespace Datomatic\LaravelLogMcp\Servers;

use Datomatic\LaravelLogMcp\Tools\DescribeLogsTool;
use Datomatic\LaravelLogMcp\Tools\GetLogEntryTool;
use Datomatic\LaravelLogMcp\Tools\QueryLogsTool;
use Datomatic\LaravelLogMcp\Tools\SummarizeLogsTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Contracts\Transport;

#[Version('0.1.0')]
class LogServer extends Server
{
    protected array $tools = [
        DescribeLogsTool::class,
        QueryLogsTool::class,
        GetLogEntryTool::class,
        SummarizeLogsTool::class,
    ];

    public function __construct(Transport $transport)
    {
        parent::__construct($transport);

        $this->name = (string) config('log-mcp.name');
        $this->instructions = (string) config('log-mcp.instructions');
    }
}
