# Changelog

## [1.1.1] - 2026-12-07

### Security
- Call arguments are recorded with secrets masked: any argument whose name
  looks like a password, key, token or secret (`pass`, `api_key`,
  `smtp_password`, `access_token`, `webservices_key`…) is stored as `***`,
  including inside JSON objects passed as strings (the `data` argument of
  create/update tools). File contents (`filecontent`, `content_base64`) keep
  only their size. `CallLog::redactArguments()` is public for hosts that log
  elsewhere.

## [1.1.0] - 2026-09-29

### Added
- `McpAudit::failureReason()` — reads whether an MCP response actually carried a
  failure. The transport answers 200 for a tool that failed: the error travels
  inside the JSON-RPC payload, either as a protocol-level `error` object or as a
  tool result flagged `isError`. Judging by the HTTP status alone recorded a
  Dolibarr 403 as a successful call, which is backwards for the two things the
  log exists for — telling support what went wrong, and showing an administrator
  which reads actually returned data. Handles both a plain JSON body and the
  SSE framing Streamable HTTP uses.

  Callers already relied on this method before it was committed: emMCP's
  `mcp.php` has called it since 1.5.0. Tagging it here so a build from clean
  checkouts produces a working module.

## [1.0.0] - 2026-09-04

Initial release.

### Added
- `CallLog` — one row per MCP call, and the count the limiter reads.
- `RateLimiter` / `Decision` — a per-user cap over a rolling window, with the
  numbers behind a refusal so the agent can act on them.
- `AlertNotifier` — email warning when a user's volume stands out, with a
  per-user cooldown claimed before sending so one busy session sends one mail.
- `McpAudit` — the façade a host entry point talks to, which also fixes the
  ordering that matters: check before dispatch, record either way, evaluate the
  alert after recording.
