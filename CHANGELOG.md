# Changelog

## 1.0.0 - 2026-11-30

- Initial release: `describe_logs`, `query_logs`, `get_log_entry` and `summarize_logs` tools.
- LineFormatter and JsonFormatter parsing, multi-line entries and exception stack traces.
- Backwards chunked reading with byte/time budget and cursor pagination.
- Redaction of sensitive keys and patterns, applied before filtering.
- Opt-in regex filtering with a PCRE backtrack limit.
- Channel allow/deny lists, gate, audit log (via `datomatic/laravel-mcp-support`).
