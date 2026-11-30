<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Route Registration
    |--------------------------------------------------------------------------
    |
    | When enabled the package registers the MCP server over HTTP at the given
    | path with the given middleware. Set "register_route" to false to wire the
    | server up yourself in routes/ai.php.
    |
    | The default guard is Laravel Sanctum. If you authenticate the endpoint
    | with a different guard (e.g. Passport's "auth:api"), override this.
    |
    */

    'register_route' => env('LOG_MCP_REGISTER_ROUTE', true),

    'path' => env('LOG_MCP_PATH', 'log-mcp'),

    'middleware' => ['auth:sanctum'],

    /*
    |--------------------------------------------------------------------------
    | Authorization Gate
    |--------------------------------------------------------------------------
    |
    | The ability checked before the server can be reached (applied as a
    | "can:" middleware). Define this gate in your own service provider to
    | decide who may access it. If the gate is left undefined the package
    | falls back to allowing local environments only. Set to null to disable
    | the gate check entirely.
    |
    */

    'gate' => 'access-log-mcp',

    /*
    |--------------------------------------------------------------------------
    | Server Identity
    |--------------------------------------------------------------------------
    |
    | Name and instructions advertised to MCP clients. Set a project-specific
    | name so the same package reused across projects stays distinguishable.
    |
    */

    'name' => env('LOG_MCP_NAME', env('APP_NAME', 'Laravel').' Logs'),

    'instructions' => env('LOG_MCP_INSTRUCTIONS', <<<'MARKDOWN'
        Read-only access to the application logs. Use `describe_logs` to discover the logging
        channels and their files, `query_logs` to read entries newest first (filter by level,
        time range, text, regex or exception class, and page with `next_cursor`),
        `get_log_entry` to read one entry with its full stack trace, and `summarize_logs` to
        count entries and find the most frequent errors. Secrets are redacted as [REDACTED].
        MARKDOWN),

    /*
    |--------------------------------------------------------------------------
    | Allowed and Denied Channels
    |--------------------------------------------------------------------------
    |
    | Channels come from config/logging.php. When "allowed_channels" is a list,
    | ONLY matching channels are exposed, and "denied_channels" still applies on
    | top. Entries accept "*" wildcards. The audit log channel below is always
    | denied when it is set.
    |
    */

    'allowed_channels' => null,

    'denied_channels' => [
        // 'payments',
    ],

    /*
    |--------------------------------------------------------------------------
    | Channel Descriptions
    |--------------------------------------------------------------------------
    |
    | What each channel holds, added to the "describe_logs" output so the
    | assistant knows where to look.
    |
    */

    'channel_descriptions' => [
        // 'payments' => 'Requests and webhooks exchanged with the payment provider.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Limits
    |--------------------------------------------------------------------------
    |
    | Log files can be huge, so every call is bounded. When a call stops
    | because of "max_bytes_scanned" or "max_scan_seconds" it returns a cursor
    | the assistant can use to continue. Lengths are in characters.
    |
    */

    'default_limit' => 20,

    'max_limit' => env('LOG_MCP_MAX_LIMIT', 100),

    'max_bytes_scanned' => env('LOG_MCP_MAX_BYTES_SCANNED', 50 * 1024 * 1024),

    'max_scan_seconds' => env('LOG_MCP_MAX_SCAN_SECONDS', 5),

    'max_message_length' => 1000,

    'max_context_length' => 2000,

    'max_stacktrace_lines' => 15,

    'max_entry_length' => 100_000,

    /*
    |--------------------------------------------------------------------------
    | Regular Expressions
    |--------------------------------------------------------------------------
    |
    | Let the assistant filter entries with a regular expression. Disabled by
    | default: a user-supplied pattern can be expensive to run. When enabled,
    | patterns are capped at "regex_max_length" characters and run with a
    | PCRE backtrack limit of "regex_backtrack_limit".
    |
    */

    'allow_regex' => env('LOG_MCP_ALLOW_REGEX', false),

    'regex_max_length' => 200,

    'regex_backtrack_limit' => 100_000,

    /*
    |--------------------------------------------------------------------------
    | Redaction
    |--------------------------------------------------------------------------
    |
    | Logs often contain secrets. Values of matching keys are replaced with
    | [REDACTED] both in JSON context ("password":"...") and in query strings
    | (password=...). Keys accept "*" wildcards and match case-insensitively.
    | "redact_patterns" are regular expressions whose matches are replaced.
    |
    | Redaction happens before filtering, so text and regex searches cannot
    | be used to guess a redacted value.
    |
    */

    'redact_keys' => [
        'password',
        'password_confirmation',
        'current_password',
        'secret',
        '*_secret',
        'token',
        '*_token',
        'api_key',
        '*_api_key',
        'apikey',
        'authorization',
        'cookie',
        'card_number',
        'cvc',
        'cvv',
    ],

    'redact_patterns' => [
        '/(?<=Bearer )[A-Za-z0-9\-._~+\/]+=*/i',
        '/\beyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+/',
        '/\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}/',
        '/\$argon2id?\$[^\s,)"\']+/',
        '/\b(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{10,}/',
        // '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit Log
    |--------------------------------------------------------------------------
    |
    | When enabled every tool call is logged with the authenticated user, the
    | arguments, the outcome and the duration. "channel" picks a logging
    | channel from config/logging.php (null = the default channel).
    |
    */

    'audit_log' => [
        'enabled' => env('LOG_MCP_AUDIT_LOG', false),
        'channel' => env('LOG_MCP_AUDIT_LOG_CHANNEL'),
    ],

];
