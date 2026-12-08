# Changelog

## [2.37.1] - 2026-12-08

Security update of the external MCP access (only relevant where it is
enabled, `DALFRED_MCP_EXTERNAL_ENABLED`).

### Security
- **The consent screen names the host that really receives the
  authorization.** dolibarr-mcp-oauth 1.4.0 reads every redirect URI with one
  strict parser, at registration, at authorization and for the host shown on
  the consent screen. Redirect URIs that PHP and a browser could read
  differently (backslash, user or password, fragment, control or non-ASCII
  characters, encoded host, malformed port, uppercase host) are refused, and
  the URI requested at authorization must be exactly a registered one. An AI
  client registered earlier with such a URI must be connected again; Claude
  and ChatGPT registrations are not affected.
- **The application name can no longer inject HTML into the consent
  screen.** It is cleaned at registration (printable characters, 100 at
  most), cleaned again at display for applications registered earlier, and no
  longer passed through the translation function, whose markers could turn
  part of it into live HTML.
- **The per-address registration limit uses the address of the connection**,
  not an `X-Forwarded-For` header anyone can set. Behind a reverse proxy, list
  the proxy addresses in the `DALFRED_OAUTH_TRUSTED_PROXIES` constant (Setup >
  Other setup). The global limit (200 per hour) remains the last-resort guard.
- Development files of a bundled third-party library (`codesniffer`) are no
  longer shipped in the ZIP.

## [2.37.0] - 2026-12-07

Completes the 2.36.0 security release for the external MCP access.

### Security
- **New right "Use the external MCP access (Claude, ChatGPT...)"**
  (Users & Groups > Permissions > Dalfred). The MCP endpoint and the OAuth
  consent screen require it, so an administrator can withdraw external access
  from one user without disabling it for everybody. On update it is granted
  **once** to the active users who could already connect (holders of a REST
  API key, or of the right to use Dalfred) where external access was in use:
  nobody connected today is cut off. After that the right is never given
  back automatically.
- The embedded MCP runtime ships with its own "deny all" `.htaccess`
  (nothing in it is meant to be served by the web server).
- Bundled copy of dolibarr-mcp-audit aligned on 1.1.1.

### Upgrade notes
- The database is updated automatically on the first page load.
- A user created after the update needs the new right to connect an AI
  client; the consent screen says so.

## [2.36.0] - 2026-12-07

Security release. Updating is recommended for every installation; it matters
most where the SQL toolkit is granted to non-administrators, where Smart
Queries are enabled, or where external MCP access is on.

### Security
- **The chat's SQL tool and the Smart Queries now run through the read-only
  engine of the MCP SQL access**, instead of a keyword filter: one statement
  per call, checked as it will be executed, inside a read-only transaction on
  a session of its own, with a time limit and a row cap. Credential columns
  and tables (passwords, API keys, tokens, sessions, the configuration table)
  cannot be read. The database connection used for the conversation history
  no longer accepts several statements in one call.
- **Smart Queries require the SQL access** an administrator grants per user
  (Setup > Permissions): list, card, result, CSV export and the chat tools.
  Saved queries are validated again each time they run.
- **Write actions wait for the user's confirmation.** When the assistant
  wants to create, modify, delete, validate or send something in Dolibarr,
  nothing is executed: the chat shows the exact action and a Confirm / Refuse
  choice. The confirmation is checked on the server, for that action and those
  arguments only, once. `DALFRED_WRITE_CONFIRMATION = 0` turns it off.
- **External images are no longer displayed in answers**; they are replaced by
  their description. Text read by the assistant (third-party names, notes,
  documents, memory, shared commands) is declared as data, not instructions,
  in its system prompt.
- **A shared memory entry or command can only be edited or deleted by its
  author or an administrator**, in the chat and on the Memory page.
- **Sending a message, closing, deleting, archiving or reopening a
  conversation needs the session's anti-CSRF token**, in a POST for the chat
  endpoints. A conversation identifier is only accepted when the conversation
  belongs to the caller. New conversation identifiers are random.
- Conversation titles are escaped in the conversation list.
- **OAuth (external MCP access)**: the consent screen shows the host that will
  receive the authorization, warns when it is not a known AI assistant and
  when the application registered recently. New clients can only register a
  redirect address on claude.ai, claude.com, chatgpt.com, chat.openai.com or
  the local machine; other hosts are added in Setup > External MCP access
  (clients already registered keep working). Consent requires the right to use
  Dalfred and no longer creates a REST API key for a user who may not have
  one. Registrations are also limited per IP address.
- Revoking an access and the Authorization self-test (Setup > External MCP
  access) check the anti-CSRF token.
- **Embedded MCP runtime 2.9.0**: downloading a document to a path on the
  server is refused, REST calls only accept relative endpoints and same-host
  redirects, more statements and columns are refused by the SQL validator,
  mcp/sdk 0.7.1.
- Uploaded SVG logos are refused when they contain anything but a passive
  picture, and the logo is served with a restrictive Content-Security-Policy.
- The `generated_files` REST endpoints require the right to use Dalfred and
  apply a per-user quota (200 files, 100 MiB; `DALFRED_FILE_GEN_MAX_FILES`,
  `DALFRED_FILE_GEN_MAX_TOTAL_SIZE`).
- The external MCP endpoint no longer returns internal error details to the
  client (they stay in the Dolibarr log). Passing the API key in the URL
  (`?DOLAPIKEY=`) still works but is discouraged: prefer OAuth or the
  Authorization header.
- Guzzle 7.17 (CVE-2026-67339, -67353, -67354, -67355, -69245, -69246).

### Changed
- The chat's SQL tool returns at most 200 rows per call (5000 for Smart Query
  results and exports) and refuses `SHOW` / `DESCRIBE`; the schema tool is
  unchanged. A Smart Query that reads a credential column, or holds more than
  one statement, no longer runs.
- Setup > Permissions states that SQL access is not filtered by Dolibarr
  permissions nor, with Multicompany, by entity.

### Upgrade notes
- The database is updated automatically on the first page load (new table
  `llx_dalfred_pending_action`, column `registration_ip`).
- Users must reload the page once (Ctrl+F5) so the browser picks up the new
  chat scripts; an older cached script gets "security token missing".
- An AI client other than Claude or ChatGPT that registers by OAuth after the
  update needs its redirect host added in Setup > External MCP access.

## [2.35.3] - 2026-11-30

### Changed
- **The update check now sends anonymous statistics** (module, Dolibarr and
  PHP versions, a non-reversible hashed installation identifier). Setup >
  Modules > "Check for updates" calls the same version file as before, with
  these parameters added: no URL, company name, e-mail, path or database type
  is sent, the module makes no other network call and adds no cron. Two
  32-character hashes stand for the installation: one of the instance secret
  (`instance_unique_id`, which never leaves the server; the paths on an
  installation that has none), one of that secret plus the host name, to tell a
  copy from its original.

## [2.35.2] - 2026-11-27

### Fixed
- **"Generate" an API key (Setup > Permissions) failed with a bare "Error" on
  some users.** Dalfred saved the key by rewriting the whole user record, which
  Dolibarr refuses for reasons unrelated to the key: an invalid or empty e-mail
  when e-mails are required (`USER_MAIL_REQUIRED`), a login holding a character
  now forbidden (`@` by default), a linked member or contact that fails to
  update, another module's trigger. Dalfred now writes only the API key,
  encrypted exactly as Dolibarr does (17 to 23), so the REST API and the user
  card read it unchanged. Reproduced in dev with a user without e-mail and a
  login with `@`: both now get a working key.
- **Admin and user pages now say why an action failed** instead of "Error":
  loading the user, saving a setting or the permissions (Permissions, SQL
  access), purging the logs, editing or deleting a knowledge entry or a smart
  query. The message names the action and gives the reason (database error,
  record not found, or a pointer to the Dolibarr log when none was given).
- Permissions tab: a toggle whose value was not saved no longer reports
  "Permissions updated". The "Generate" link checks the page's current token
  (it was refused, silently, when the token rolls on each call), and an
  expired token now says so.

## [2.35.1] - 2026-11-17

### Fixed
- **Mistral Large 4 failed on every tool call.** Large 4 (and
  `mistral-large-latest`, which Mistral moved from Large 3 to Large 4 in
  November) reasons before answering and returns its content as a list of
  blocks; NeuronAI 3.15 expected a string ("must be of type string, array
  given") and, on a plain answer, read the wrong field. Dalfred now uses a
  Mistral provider that keeps the text and drops the reasoning. Every model in
  the Mistral list passed a tool-call round trip on 2026-11-17; the other
  Mistral models were not affected.
- **Updating by unzipping over an older version left the standalone MCP server
  in place.** 2.35.0 stopped shipping `dolibarr-mcp-server/public/` (an
  unauthenticated MCP server under the web root) and `bin/`, but unzipping
  never deletes anything. The update now removes them (only those paths, only
  inside the module folder, symbolic links never followed). If the web server
  lacks the rights, Setup > Diagnostic says so and names the folders to delete;
  reactivating the module retries.
- Mistral list: `mistral-large-latest` was labelled "Large 3" and now points to
  Large 4; `magistral-small-latest` now points to Mistral Small 4. Labels and
  the context gauge (1M tokens for `mistral-large-latest`) follow. No model
  removed, the recommended one is unchanged (Mistral Medium 3.5).

## [2.35.0] - 2026-11-17

Dalfred no longer breaks, and no longer breaks other modules, when another
module or the Dolibarr core loads its own copy of a shared library.

### Fixed
- **MCP endpoint: HTTP 500 on `tools/list` and tool calls when another copy of
  psr/log 1.x was already loaded.** Dolibarr runs every module in one PHP
  process, and the core itself ships psr/log 1.x (`includes/Psr/Log`). Once
  that interface was loaded, the runtime's psr/log 3 classes could not
  implement it: "Declaration of Psr\Log\AbstractLogger::emergency(...) must be
  compatible with ...". Reproduced on 2.34.0, the same failure emMCP met in
  production on 2026-11-11.
- **Chat: another module's guzzle could take the place of Dalfred's.** NeuronAI
  would then send every provider request through a foreign, possibly
  incompatible copy. Conversely, Dalfred's autoloader, loaded on every page by
  its hooks, answered for other modules' guzzle and psr/http-* classes.
- An OAuth client left idle for about a month could no longer sign in
  (dolibarr-mcp-oauth 1.2.0, already in emMCP 1.9.0). Token refusals now name
  their precise reason ("already used", "unknown client_id").

### Changed
- **Isolated dependencies.** The release package prefixes every third-party
  namespace with php-scoper: the module's own tree (NeuronAI, guzzle, psr/http-*,
  pdfparser) under `DalfredVendor\`, the MCP runtime's (mcp/sdk dependencies,
  psr/log, guzzle, symfony...) under `DalfredMcpVendor\`. `Dalfred\`,
  `DolibarrMcp\` and `Mcp\` stay as they are, so modules that extend the MCP
  runtime are unaffected. Both trees use an authoritative classmap. The build
  proves it each time: it reproduces both failures on the unprefixed package,
  then runs a user message, a provider call, the chat's MCP tools and an MCP
  `initialize` + `tools/list` next to foreign psr/log 1.x, psr/http-message 1.0,
  guzzle and NeuronAI copies.
- **Readable refusal instead of a fatal error.** Before the MCP runtime is used
  (external endpoint and chat), its key types are checked to come from its own
  directory; a type defined elsewhere is reported with the file that defined
  it. A fatal error that still happens is recorded.
- **Setup > Diagnostic** shows whether the libraries are isolated, any conflict
  detected, and the last runtime failure.

### Security
- The package no longer ships `dolibarr-mcp-server/public/` and `bin/`. The
  module never used them, but `public/index.php` sat under the web root: a
  standalone MCP server answering without authentication and taking the
  Dolibarr URL to call from a request header. Customers updating by unzipping
  over an existing install should delete `custom/dalfred/dolibarr-mcp-server/public/`.

### Build
- The runtime and the three bundled libraries must be clean checkouts at their
  pinned tags (runtime 2.7.0, oauth 1.2.0, sql 1.1.1, audit 1.1.0), as in emMCP.

## [2.34.0] - 2026-10-14

The model lists in the AI configuration are up to date. A model you already
chose stays selected after the update; the new ones are simply added.

### Added
- **Anthropic**: Claude Sonnet 5.5 (now the recommended one), Opus 5.5,
  Fable 5.1, Haiku 5.5 and Opus 5.
- **OpenAI**: GPT-6.1 Sol (recommended), GPT-6 Sol, Luna and Astra, plus
  GPT-5.6 Luna and GPT-5.4 Nano.
- **Mistral**: Mistral Large 4 (1M-token context). `mistral-large-latest`
  still points to Large 3 on Mistral's side, so both are listed.
- **Google**: Gemini 3.8 Flash (recommended), Gemini 4 Argon, Gemini 3.7 Flash,
  3.6 Flash and 3.5 Flash-Lite.
- GPT-6 models get image and PDF attachments, like GPT-5.

Every listed model was checked against the provider's API on 2026-10-14, and
the newest of each provider ran the full test conversation with tools.

### Fixed
- **Claude Opus 4.1 and every Claude model before 4.5 have been retired by
  Anthropic**: an installation still set to one of them got an error on every
  message. On update, such a setting moves to the closest model still served
  (Opus → Opus 4.8, Sonnet → Sonnet 4.6, Haiku → Haiku 4.5), and the same goes
  for `mistral-large-2411` and `pixtral-large-latest` (→ Mistral Large 3).
  Older models that still work are left as they are.
- The context gauge used 1M tokens for Claude Sonnet 4.5; it has 200K.

## [2.33.0] - 2026-10-06

Concerns the external MCP access (OAuth connectors: claude.ai, ChatGPT,
Claude Desktop). Same fixes as emMCP 1.7.0, which embeds the same OAuth
library (1.1.0) and MCP runtime (2.6.1).

### Security
- **Removing a user's REST API key did not end their OAuth access.** The key
  the tools act through was regenerated on every MCP call when missing, so the
  natural way for an administrator to cut someone's access was silently undone
  by the next request. The key is now created only when the user consents;
  removing it, or disabling the user, ends every OAuth access they gave.
- **An authorization code or refresh token could be used several times at
  once**; now exactly one request gets tokens, and a code or refresh token
  presented a second time revokes everything issued under that grant.
- The consent form always requires its CSRF token, whatever the global setting.
- Client registration is capped at 50 per hour; clients that never obtained a
  token are purged after a day.

### Added
- **Granted accesses** on the external MCP page: every AI client a user
  connected, when it was granted and last renewed, and a Revoke button.
- **Authorization header check** on the same page: says whether the header
  reaches PHP, and which line to add for Apache or nginx if it does not.
- Authorization responses carry `iss` (RFC 9207).

### Fixed
- **Claude Desktop (mcp-remote) could not connect**: it rejected the OpenID
  discovery document, which lacked `jwks_uri`. That route now has its own
  document; claude.ai, ChatGPT and Claude Code are unaffected.
- `client_secret_basic` works under PHP-FPM.
- Creating a supplier or customer without a code now lets Dolibarr number it,
  instead of leaving it without a code or failing with a 500.

## [2.32.0] - 2026-09-22

### Fixed
- **Searches by e-mail, name or phone returned the wrong record instead of no record.**

  A customer reported that Dalfred answered again, but could no longer find
  third parties or contacts by e-mail, name or phone. The activity log showed
  the assistant looking up an address and confidently presenting a company with
  a completely different e-mail. The tool call had succeeded; only the filter
  had gone missing.

  `dolibarr_list` accepts a `filters` argument, documented to the model as
  "filter by field values". Its decoded keys were merged straight into the HTTP
  query string — and Dolibarr's router binds only the parameters an endpoint
  declares in its `index()` signature, discarding every other query parameter
  without a word. `GET /thirdparties?email=…` therefore ran as a plain
  unfiltered list. None of the endpoints that matter accept the names a model
  naturally reaches for: `thirdparties` has no `email` or `name`, `contacts`
  has no `email`, `invoices` has no `socid` and its `status` expects
  `draft`/`unpaid`/`paid`/`cancelled` rather than a number.

  What made this worse than an outright failure is that it was invisible. An
  unfiltered list looks exactly like a successful match, so the assistant had
  no way to know its filter had been ignored and presented the first unrelated
  row as the answer — a plausible, well-formed, wrong reply.

  Filters are now translated before the request. Every key resolves to a native
  endpoint parameter, a known alias (`socid` becomes whatever the endpoint
  really expects, `name` becomes `nom`/`label`/`title`/`subject` depending on
  the resource), a SQL filter on the matching column, or an explicit refusal
  naming the supported alternative — never to silence. An empty result now
  means "no match" rather than "filter dropped".

  The assistant is also told, in its tool documentation, that thirdparties and
  contacts are separate resources: not finding an address among companies does
  not mean the person is absent, and it should search contacts too.

### Changed
- Embedded MCP server updated to 2.6.0, which carries the filter fix and
  corrects the filtering examples given to the model — several taught the wrong
  field names, and one labelled prospects as suppliers.

## [2.31.1] - 2026-09-08

### Fixed
- **Conversations definitively stuck on Gemini with an HTTP 400 "Unknown name" error.**

  A customer reported a thread that answered an error to every question, on a
  recent version, after several upgrades had already been installed. The
  activity log showed the same failure repeating every few minutes:

  ```
  HTTP 400 during POST gemini-2.5-flash:generateContent
  "Invalid JSON payload received. Unknown name \"1\" at 'contents[32].parts':
   Cannot find field."   status: INVALID_ARGUMENT
  ```

  Root cause is a PHP array that is no longer a *list*. `Providers/Gemini/HandleChat.php`
  picks the function calls out of a model response with `array_filter()`, which
  preserves the original keys. When Gemini emits a `text` or `thought` part
  *before* the `functionCall` — routine behaviour with the 2.5 models — the
  surviving array starts at key 1. `json_encode()` then serialises it as an
  object `{"1": ...}` instead of an array, and `Providers/Gemini/MessageMapper::mapToolsResult()`
  copies those keys straight into the `parts` payload. Google's schema wants a
  list, so the request is rejected.

  What turned a transient glitch into a permanent one is that the malformed
  message was *persisted*. `AbstractChatHistory::deserializeToolCallResult()`
  rebuilds the tools with a key-preserving `array_map()`, so the hole came back
  on every load and was re-sent on every turn. The customer's thread had been
  opened four months earlier: the corruption lived in their data, not in the
  code they kept updating, which is why no upgrade ever fixed it.

  The new `Dalfred\Chat\ToolListNormalizer` reindexes the tools carried by
  `ToolCallMessage` and `ToolResultMessage` whenever they are not a proper list.
  `SafeSQLChatHistory` calls it in three places: on `load()`, so an already
  corrupted thread heals itself and the repaired history is written back once;
  on `addMessage()`, so a malformed message coming from the provider never
  reaches the database; and on `setMessages()`, as a last check before any
  write. Healthy histories cost one `array_is_list()` call and are left
  untouched.

  This is the same end-user symptom as the broken alternation repaired in
  2.28.0 — a thread that answers an error to everything — reached through a
  completely different route. Both are now self-healing: the next message sent
  on an affected thread repairs it.

## [2.31.0] - 2026-09-04

### Added
- **MCP call log, rate limit and alerting**, in a new admin tab *"Activité MCP"*.

  Dolibarr permissions say *what* a user may read; they say nothing about *how
  much*. An employee entitled to look up customers one at a time is not thereby
  entitled to pull the whole customer base in an afternoon, and until now
  nothing in the MCP surface noticed the difference. This adds the missing half.

  - **Call log** — one row per MCP call: who, which tool, with which arguments,
    how long it took, and whether it succeeded. For support when a customer
    reports a problem, and for traceability when someone asks what an agent
    actually read. Tool *results* are never stored: a log that copies the data
    it is meant to police becomes a second copy to protect. Arguments are
    recorded (that is what makes a call auditable) but can be switched off.
  - **Rate limit** — a per-user cap on tool calls over a rolling window.
    Refusals answer with the numbers, so the agent knows to wait rather than
    retry blindly. Only tool calls count: connecting and listing tools consume
    nothing, and refused calls are recorded but not counted, so a retrying
    client cannot deepen its own hole.
  - **Email alert** — warns an administrator when a user's volume stands out,
    with a per-user cooldown so one intensive session sends one mail rather
    than fifty.

  Both the limit and the alert are **off by default**: only the administrator
  knows what normal use looks like on their instance. Logging is on, because an
  MCP surface with no trail is not something to end up with by omission.

  Shared with emMCP through the new `dolibarr-mcp-audit` library, so a fix
  benefits both.

## [2.30.1] - 2026-09-02

### Fixed
- **`CAST(x AS DECIMAL(20,6))` was refused as a syntax error** by the MCP SQL
  tool. `CAST` was never the problem — `DECIMAL(20)` and `CHAR(10)` worked —
  the comma inside the type parameters was, which made formatting amounts with
  a scale impossible. Types with a scale are accepted now, including inside
  aggregates and `CONVERT`. Everything else still fails closed, and the SQL
  hardening suite is unchanged.

## [2.30.0] - 2026-09-02

### Added
- **New MCP tool `dolibarr_environment`.** An external agent can now ask what it
  is connected to instead of finding out through calls that fail: Dolibarr and
  PHP versions, the version of Dalfred serving the session, the MCP server
  version, the list of enabled Dolibarr modules, the entity, whether
  multicompany is active, and whether read-only SQL was granted to it.

  Two uses. For the agent: knowing the Dolibarr version and which modules exist
  lets it adapt its calls, and look up version-specific behaviour when needed,
  rather than discovering absent endpoints one refusal at a time. For you:
  asking the assistant "which version of the module is this install running?"
  now has an answer, which is the quickest way to tell whether a customer is up
  to date.

  The tool is ungated on purpose — knowing what you are connected to should not
  itself require a grant — and takes no parameters.

## [2.29.3] - 2026-08-28

### Fixed
- **A large tool result could break the conversation permanently.** Found in a
  customer's activity log, where the chain was visible end to end: a schema
  analysis returned a very large result, the history write was refused by MySQL
  with *"Got a packet bigger than 'max_allowed_packet' bytes"*, so the
  assistant message was never stored — and the hole it left bricked the thread
  on the next turn with the alternation error fixed in 2.28.0.

  2.28.0 already stopped the thread from dying, but the turn was still lost
  every time. The cause is fixed here: tool payloads were capped at 8 000
  characters *except* for the latest call/result pair, deliberately kept intact
  so the model could re-read it on the immediate follow-up. That grace had no
  upper bound, and since the whole history is rewritten in a single UPDATE, one
  oversized result was enough to make the row unwritable.

  The grace now stops at an absolute ceiling of 256 KB — far above any
  legitimate payload, far below any realistic `max_allowed_packet` (1 MB on a
  default XAMPP). A result of 98 KB is still persisted untouched; one of 588 KB
  is elided rather than lost. The ceiling applies even when payload truncation
  is switched off, since it exists to keep the write within what the server
  accepts, not to save context.

## [2.29.2] - 2026-08-28

### Fixed
- **The new SQL permission was shown in English** on the user permissions
  screen. Dolibarr translates a permission through a `Permission<id>` key, and
  the one for `sqlquery` was missing; the other five Dalfred permissions had
  theirs. Added in French, English and Bulgarian.

## [2.29.1] - 2026-08-26

### Fixed
Three things a real session driving the MCP SQL tools ran into.

- **Schema exploration returned a truncated slice.** `dolibarr_sql_schema`
  called without a table listed every column of every table — around 380 KB on
  an ordinary instance, which the server then cut at 200 tables in alphabetical
  order. The answer stopped part-way through the alphabet and common tables such
  as `llx_facture` were simply absent, with nothing telling the caller. It now
  returns table names only in that case (393 tables in 13 KB on the same
  instance, complete), and the columns are one call away on the table that
  matters.
- **An exact table name behaved as a prefix.** Asking for `llx_facture` returned
  `llx_facture`, `llx_facturedet`, `llx_facture_extrafields` and a dozen more —
  large enough to break a client's response limit, which is why the exact name
  appeared to fail while a shortened one worked. An exact match now wins; the
  prefix behaviour is kept for a name matching no table.
- **`duration_ms` was always 0** for anything fast: the value was rounded to an
  integer. It is fractional now.

### Changed
- **`SELECT *` is allowed on ordinary tables.** It used to be refused on
  principle, on the grounds that a third-party module table could hold a key
  nobody had listed. That reasoning still stands, so instead of assuming, the
  columns the star stands for are now resolved and run through the same policy:
  the query is allowed where nothing sensitive is exposed, and refused — naming
  the offending column — where something is. `SELECT * FROM llx_societe` works;
  `SELECT * FROM llx_user` is refused because of `pass`. If the columns cannot
  be resolved at all, the refusal stands: "could not find out" must never be
  read as "nothing to hide".
- The schema tool's description now states that `datef` and `date_lim_reglement`
  are `date` while `datec` and `tms` are `datetime`, in server time.

## [2.29.0] - 2026-08-25

### Added
- **Read-only SQL access over MCP.** An external MCP client (claude.ai, Claude
  Code, any HTTP MCP client) can now query the Dolibarr database directly for
  reporting, through two tools: `dolibarr_sql_query` and `dolibarr_sql_schema`.
  The feature already existed in emMCP; Dalfred now offers exactly the same one,
  from the same shared code, so a customer running both modules gets the same
  behaviour either way.
- **New admin tab, "MCP SQL access."** Named that way on purpose: it governs
  *only* the SQL exposed through the external MCP endpoint. The SQL tools the
  agent uses inside the chat are configured in "Toolkit permissions" and are
  unaffected — the tab says so at the top.
- **Disabled by default, behind four independent conditions**, each of which
  refuses on its own: the global switch, the new Dolibarr right
  `dalfred->sqlquery->read` (granted to nobody by default, admins included), a
  per-user opt-in, and a multi-company guard. While any one of them is missing,
  the SQL tools are not merely blocked — they never appear in `tools/list` at
  all, because the MCP runtime excludes them from discovery.
- **Configurable limits**: maximum rows returned, statement timeout, maximum
  response size, and an audit trail that can be reduced to query hashes when
  the query text itself is too sensitive to store.
- **Audit trail** of every attempt, allowed or refused, in the new admin tab.
  Query *results* are never recorded.

### Security
- Only read statements are accepted, and the check is not a keyword scan: a
  lexer first refuses multi-statement text and executable comments, then a real
  SQL parser must produce a tree whose clauses all belong to a whitelist, then
  a policy is applied to every table, column and function in it. Consequences:
  UNION, CTEs, nested subqueries, joins and aggregates all work, while a write
  keyword sitting inside a string literal — `WHERE label = 'update stock'` — is
  correctly read as data and not as a statement.
- Credential columns (`password`, `api_key`, `token`, `secret`, …) are refused
  wherever they appear, whatever the alias, as are `information_schema`,
  `mysql`, and the modules' own token, audit and permission tables.
- Queries run on the Dolibarr credentials but on a **separate mysqli session**,
  with a mandatory statement timeout, a pinned SQL mode and a READ ONLY
  transaction, so none of that leaks into the application connection.

## [2.28.0] - 2026-08-25

### Fixed
- **Conversations permanently stuck on an error.** A thread could reach a state
  where every single message came back as *"An error occurred while processing
  your message."*, with no way out other than starting a new conversation. The
  cause was a corrupted message history: NeuronAI validates the whole
  user/assistant alternation on every write, so one bad position anywhere makes
  the thread unusable forever (`Invalid message sequence at position N`).
  The repair pass that was supposed to prevent this reset its expectations after
  every tool message, which let two real corruptions through — both of them
  produced by a turn interrupted mid-flight (PHP timeout on a long generation,
  fatal error, provider hanging up):
  - the assistant answer lost **after** the tool result was already saved;
  - the assistant answer lost right after the user's message, with a legitimate
    assistant message before it.
  The repair now mirrors the validator's state machine exactly, and runs when
  the next message is written rather than when the thread is loaded — so it can
  tell a dead turn from one still running in async mode. **Threads already
  broken repair themselves as soon as the user sends another message**, no
  manual intervention needed.

### Changed
- **Chat messages are now translated.** Every message the chat can return —
  error messages, the `/help` command listing, attachment warnings, the
  placeholders inserted when repairing a conversation — went through
  `$langs->trans()` and is available in French, English and Bulgarian. Non-French
  speaking users used to receive French error messages regardless of their
  Dolibarr language.
- **The assistant is told the user's interface language.** The system prompt
  said "French by default"; it now carries the user's actual Dolibarr language
  and instructs the agent to answer in it, tool results included.
- **A dedicated message for a corrupted conversation**, replacing the generic
  error: it tells the user the thread has just been repaired and that sending
  the message again is enough.
- **The full-screen chat page now receives the JavaScript translation table.**
  Only the widget injected it, so on `chat.php` every JS string silently fell
  back to its hardcoded French default — drop zone, expired attachment,
  unsupported file type, copy feedback, shared-command badge, timeout message —
  whatever the user's language. The table is now built once in
  `dalfred_js_translations()` and injected by both.

### Added
- Errors raised outside the agent run (configuration, MCP handshake, attachment
  ingestion, a fatal thrown before the agent exists) are now recorded in the
  admin **Activity log**. They previously only reached `dolibarr.log`, which is
  usually out of reach on a customer instance.
- Regression tests covering conversation repair: interrupted tool turn, orphan
  user message, consecutive same-role messages, leading assistant message,
  in-flight async turn left untouched, and repair idempotency.

## [2.27.1] - 2026-08-04

### Fixed
- **Top bar robot icon size.** The Dalfred icon in the top-right toolbar
  (widget toggle, next to the fullscreen chat icon) was noticeably larger
  than the neighboring Dolibarr icons (print, help…). It is now sized to
  visually match them. Also applies to a custom brand logo when one is
  uploaded.

## [2.27.0] - 2026-07-16

### Added
- **Optional external MCP access.** Dalfred can now expose its Dolibarr MCP
  server as a remote Streamable HTTP endpoint with OAuth 2.1 (claude.ai
  connectors, Claude Code, any HTTP MCP client), in addition to the built-in
  chat. **Disabled by default** — enable it from the new admin tab
  *"Accès externe MCP"* (toggle `DALFRED_MCP_EXTERNAL_ENABLED`). While
  disabled, the endpoint returns HTTP 403. Uses the shared
  `dolibarr-mcp-oauth` library (same OAuth 2.1 / PKCE S256 / sha256-hashed
  tokens as the emMCP module); OAuth data lives in the new
  `llx_dalfred_oauth_*` tables. Requires the Dolibarr REST **API** module.

## [2.26.1] - 2026-07-14

### Changed
- **Cloud model lists refreshed (July 2026)** — IDs were reconciled with the providers' official catalogues and live `/models` endpoints, then checked through Dalfred's native API surfaces:
  - **Anthropic**: added **Claude Fable 5** (`claude-fable-5`) and **Claude Sonnet 5** (`claude-sonnet-5`), retained every currently returned Claude API model, and switched pre-4.6 entries to their pinned IDs. Opus 4.8 remains the first recommended selector entry and provider-switch fallback; the existing configured default remains Sonnet 4.6.
  - **OpenAI**: added **GPT-5.6 Sol** (`gpt-5.6-sol`, flagship of the GPT-5.6 family launched 2026-07-09, new recommended model). The two sibling tiers are deliberately not listed yet: `gpt-5.6-terra` consistently returns "insufficient permissions" on standard keys (verified-org gated) and `gpt-5.6-luna` still fails intermittently with the same 401 during the ongoing rollout (~2 failures out of 5 pings on 2026-07-14). Both remain reachable through the "Other / Custom" entry and already resolve to the right context window in `ModelCapacityRegistry`; relist them once `tools/check_models.php` passes reliably. Previous GPT-5.x/4.x entries are all still active and kept.
  - **Mistral**: removed deprecated `magistral-medium-latest`; refreshed the general, reasoning, code and Ministral families using maintained `*-latest` aliases whose API metadata confirms chat completion and function calling support. Mistral Medium 3.5 is now the first recommended entry and provider-switch fallback instead of Mistral Large.
  - **Gemini**: completed the current general-purpose catalogue with Gemini 3 Flash Preview plus the still-active Gemini 2.5 Pro and Flash-Lite; media, Live, agent-only and shut-down models remain excluded.
- **Model metadata**: refreshed context windows from the live provider metadata (Claude 5/4.6/4.5, GPT-5.6, current Mistral/Ministral families and Gemini), and aligned Mistral image-upload capability with the current multimodal model metadata.

### Added
- **`tests/ConfigServiceModelListsTest.php`**: static invariants on the curated model lists — non-empty per cloud provider, IDs consistent with the provider-prefix contract used by the provider-switch fallback, every exposed model resolves to a real capacity in `ModelCapacityRegistry` (never the generic 150k fallback), and presence/absence of the July 2026 key models.

## [2.26.0] - 2026-07-07

### Fixed
- **"Create a project" (and any tool call with an imperfect resource name) no longer fails with an opaque CSRF/HTML error** (customer report): the embedded MCP server now canonicalizes resource names on every tool — singular (`project` → `projects`), capitalization (`Invoices` → `invoices`), underscores (`supplier_invoices` → `supplierinvoices`) and frequent French nouns (`facture`, `devis`, `tiers`) are auto-corrected when they match a known Dolibarr core endpoint, while custom-module endpoint names pass through untouched. Endpoints can no longer escape `/api/index.php/` via a leading slash (the actual mechanism behind the CSRF page), and non-API error responses are turned into short actionable messages instead of kilobytes of raw HTML. See the dolibarr-mcp-server changelog for details; validated end-to-end on a live instance (agent-driven project creation, French/singular/case variants, unknown-resource error path).
- **Support diagnostics (admin "About" page) now show the real Dolibarr root URL and REST endpoint** instead of only `DOL_URL_ROOT`, which can legitimately be empty on root installations and was misleading during support analysis.

### Changed
- **MCP connection is request-scoped for embedded Dalfred calls**: Dalfred passes the Dolibarr URL and the current user's API key directly to the embedded MCP container (`ConnectionConfig`) instead of mutating process-wide environment variables. This is safer for PHP-FPM worker reuse and multicompany contexts.

## [2.25.0] - 2026-07-07

### Added
- **Smart Queries can now be shared (or made private again) through the agent**: the `smart_query_update` tool gained a `scope` parameter (`private`/`shared`) and `smart_query_save` accepts an optional `scope` at creation time (default stays `private`). Previously the tool schema did not expose the field at all, so when a user asked the agent to share a saved query, the model would pass `scope` anyway and the call crashed with `Unknown named parameter $scope` — the agent retried, failed silently each time, and eventually gave up (observed live during a customer demo). Invalid values are rejected with an explicit error; ownership rules are unchanged (only the owner can modify a query). Covered by the new `tests/SmartQueryScopeTest.php`.

### Changed
- **DirectMcpBridge adapted to the official MCP PHP SDK**: the embedded dolibarr-mcp-server migrated from `php-mcp/server` to the official `mcp/sdk`, moving the `McpTool` and `Schema` attributes to the `Mcp\Capability\Attribute` namespace. Only the imports changed — reflection, coercion and error handling are untouched. Validated in the PHP 8.1 container with all 20 tools loading and executing.
- The embedded MCP server now normalizes `{"id": …}` / `{"rowid": …}` list filters into `t.rowid` sqlfilters, because many Dolibarr list endpoints silently ignore raw `id` query params (see the dolibarr-mcp-server changelog for details).

### Fixed
- **`DalfredMigrations::MODULE_VERSION` resynchronized with the module version**: the constant was lagging at 2.23.0 while the descriptor was at 2.24.3. No migration above 2.22.0 exists yet so nothing was actually skipped, but any future migration tagged above 2.23.0 would silently never run on customer installs. Both versions are now bumped together, as required.

This public repository starts from the Dalfred 2.24.x codebase.

Earlier private development history is intentionally not imported because it contained internal development notes and environment-specific information that are not suitable for a public repository.

## 2.24.x

- Added resilience around empty provider responses.
- Improved tool-call handling and diagnostics.
- Improved context-window handling for supported AI models.
- Added/extended test coverage for chat-history integrity scenarios.
- Continued improvements to file attachments, generated files, knowledge entries, slash commands, and token usage observability.

Future public releases will use this changelog normally.
