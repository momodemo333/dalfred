<?php

declare(strict_types=1);

namespace Dalfred\Service;

use Dalfred\MCP\McpRuntimeLoader;

/**
 * The single path through which Dalfred runs a user- or model-written SELECT.
 *
 * Used by the chat's `mysql_select_query` tool and by the Smart Queries (chat
 * tool, result page, inline test, CSV export). It deliberately reuses what the
 * external MCP endpoint already relies on, instead of a keyword blacklist:
 *
 *  - DolibarrMcp\Sql\SqlReadOnlyValidator: lexer (one statement, executable
 *    comments read as code), parser, whitelist of clauses, then the policy over
 *    every table, column and function (credentials and session tables refused);
 *  - DolibarrMcpSql\SqlGateway: a session of its own (mysqli, one statement per
 *    call), pinned SQL mode, statement timeout, READ ONLY transaction,
 *    unbuffered reads with row and byte caps.
 *
 * The text that is validated is the text that is executed: the validator
 * returns the statement to run and nothing else reaches the driver.
 */
class ReadOnlySqlService
{
    /** Rows returned to the model by default. */
    public const DEFAULT_MAX_ROWS = 200;

    /** Upper bound of the engine's policy (SqlPolicy::HARD_MAX_ROWS). */
    public const HARD_MAX_ROWS = 5000;

    private const DEFAULT_TIMEOUT_SECONDS = 20;

    private const DEFAULT_MAX_BYTES = 1048576;

    /** @var \DoliDB */
    private $db;

    private int $userId;

    private string $source;

    /**
     * @param \DoliDB $db     Dolibarr database handler (audit trail only)
     * @param int     $userId Dolibarr user the query runs for
     * @param string  $source Origin recorded in the audit trail: chat, smartquery, export
     */
    public function __construct($db, int $userId, string $source = 'chat')
    {
        $this->db = $db;
        $this->userId = $userId;
        $this->source = $source;
    }

    /**
     * Check a statement without running it (Smart Query save / update).
     *
     * `{{param}}` placeholders are replaced by a neutral literal first, since a
     * saved query is validated again, with its real values, at execution time.
     *
     * @return array{valid: bool, code?: string, error?: string}
     */
    public function check(string $sql): array
    {
        $probe = (string) preg_replace('/\{\{\w+\}\}/', "'x'", $sql);

        try {
            $this->validator(self::DEFAULT_MAX_ROWS)->validate($probe);
        } catch (\Throwable $e) {
            return $this->refusal($e);
        }

        return ['valid' => true];
    }

    /**
     * Validate then run one read-only statement.
     *
     * @param string   $sql      Statement as written by the user or the model
     * @param int|null $maxRows  Row cap (default 200, never above 5000)
     * @param int|null $maxBytes Response size cap in bytes (default 1 MiB)
     *
     * @return array{success: bool, code?: string, error?: string, columns?: array<int, string>,
     *               rows?: array<int, array<string, mixed>>, row_count?: int, truncated?: bool, duration_ms?: float}
     */
    public function run(string $sql, ?int $maxRows = null, ?int $maxBytes = null): array
    {
        $maxRows = max(1, min($maxRows ?? self::DEFAULT_MAX_ROWS, self::HARD_MAX_ROWS));
        $maxBytes = max(1024, $maxBytes ?? self::DEFAULT_MAX_BYTES);

        try {
            $validated = $this->validator($maxRows)->validate($sql);
        } catch (\Throwable $e) {
            $refusal = $this->refusal($e);
            $this->audit($sql, 0, 0, 0, false, $refusal['code']);

            return ['success' => false, 'code' => $refusal['code'], 'error' => $refusal['error']];
        }

        $started = microtime(true);
        try {
            $this->loadSqlLibrary();
            $gateway = new \DolibarrMcpSql\SqlGateway($this->timeoutSeconds(), $maxRows, $maxBytes, '[DALFRED]');
            $outcome = $gateway->runSelect($validated);
        } catch (\Throwable $e) {
            $this->log('SQL query failed for user ' . $this->userId . ': ' . $e->getMessage());
            $this->audit($validated, (int) round((microtime(true) - $started) * 1000), 0, 0, false, 'SQL_EXECUTION_ERROR');

            return [
                'success' => false,
                'code' => 'SQL_EXECUTION_ERROR',
                'error' => 'The query could not be executed: ' . $this->publicDriverMessage($e->getMessage()),
            ];
        }

        $this->audit($validated, (int) round($outcome['duration_ms']), $outcome['row_count'], $outcome['bytes'], true, null);

        return [
            'success' => true,
            'columns' => $outcome['columns'],
            'rows' => $outcome['rows'],
            'row_count' => $outcome['row_count'],
            'truncated' => $outcome['truncated'],
            'duration_ms' => $outcome['duration_ms'],
        ];
    }

    /**
     * @return \DolibarrMcp\Sql\SqlReadOnlyValidator
     *
     * @throws \RuntimeException when the runtime or the SQL library is missing
     */
    private function validator(int $maxRows)
    {
        $this->loadRuntime();

        $policy = new \DolibarrMcp\Sql\SqlPolicy(MAIN_DB_PREFIX, [
            'maxRows' => $maxRows,
            'timeoutSeconds' => $this->timeoutSeconds(),
        ]);
        $timeout = $this->timeoutSeconds();
        $loadSqlLibrary = function (): void {
            $this->loadSqlLibrary();
        };

        return new \DolibarrMcp\Sql\SqlReadOnlyValidator(
            $policy,
            null,
            // Makes SELECT * decidable: the star is expanded against the real
            // columns, so a credential column cannot hide behind it.
            static function (string $table) use ($policy, $timeout, $loadSqlLibrary): array {
                if (!$policy->isTableAllowed($table)) {
                    return [];
                }
                $loadSqlLibrary();

                return (new \DolibarrMcpSql\SqlGateway($timeout, 1, 1024, '[DALFRED]'))->listColumns($table);
            }
        );
    }

    /**
     * The validator lives in the MCP runtime.
     */
    private function loadRuntime(): void
    {
        if (!McpRuntimeLoader::ensureLoaded() || !class_exists(\DolibarrMcp\Sql\SqlReadOnlyValidator::class)) {
            throw new \RuntimeException('The Dalfred MCP runtime is not installed; SQL access is unavailable.');
        }
    }

    /**
     * The gateway and the audit trail live in the dolibarr-mcp-sql library.
     */
    private function loadSqlLibrary(): void
    {
        if (class_exists(\DolibarrMcpSql\SqlGateway::class, false)) {
            return;
        }
        $bootstrap = dirname(__DIR__, 2) . '/lib/dalfred_mcp_bootstrap.php';
        if (is_file($bootstrap)) {
            require_once $bootstrap;
        }
        if (!\function_exists('dalfred_mcp_sql_autoload') || !\function_exists('dol_buildpath')
            || \dalfred_mcp_sql_autoload() === null || !class_exists(\DolibarrMcpSql\SqlGateway::class)) {
            throw new \RuntimeException('The dolibarr-mcp-sql library is not installed; SQL access is unavailable.');
        }
    }

    private function timeoutSeconds(): int
    {
        $configured = \function_exists('getDolGlobalInt') ? (int) \getDolGlobalInt('DALFRED_CHAT_SQL_TIMEOUT') : 0;

        return $configured > 0 ? $configured : self::DEFAULT_TIMEOUT_SECONDS;
    }

    /**
     * @return array{valid: false, code: string, error: string}
     */
    private function refusal(\Throwable $e): array
    {
        if ($e instanceof \DolibarrMcp\Sql\SqlValidationException) {
            return ['valid' => false, 'code' => $e->code(), 'error' => $e->getMessage()];
        }

        $this->log('SQL validation unavailable: ' . $e->getMessage());

        return ['valid' => false, 'code' => 'SQL_UNAVAILABLE', 'error' => $e->getMessage()];
    }

    /**
     * Keep the part of a driver error the author of the query needs (unknown
     * column, syntax near...), drop anything else.
     */
    private function publicDriverMessage(string $message): string
    {
        if (strpos($message, 'Query execution failed: ') === 0) {
            return substr($message, 0, 500);
        }

        return 'check the table and column names.';
    }

    /**
     * Best-effort audit trail (llx_dalfred_sql_audit, shown in Setup > SQL access).
     */
    private function audit(string $sql, int $durationMs, int $rowCount, int $bytes, bool $success, ?string $errorCode): void
    {
        try {
            global $conf;
            if (!\function_exists('dol_buildpath')) {
                return;
            }
            $this->loadSqlLibrary();
            (new \DolibarrMcpSql\SqlAudit($this->db, $conf, \dalfred_sql_config()))
                ->record($this->userId, $sql, $durationMs, $rowCount, $bytes, $success, $errorCode, $this->source);
        } catch (\Throwable $e) {
            $this->log('Could not audit a SQL query: ' . $e->getMessage());
        }
    }

    private function log(string $message): void
    {
        if (\function_exists('dol_syslog')) {
            \dol_syslog('[DALFRED] ' . $message, LOG_WARNING);
        }
    }
}
