<?php

declare(strict_types=1);

namespace Dalfred\Tools;

use Dalfred\Service\ReadOnlySqlService;
use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\Tool;
use NeuronAI\Tools\ToolProperty;

/**
 * The chat's read-only SQL tool (`mysql_select_query`).
 *
 * Until 2.35.3 this class extended NeuronAI's MySQLSelectTool, which checks a
 * comment-stripped copy of the statement against a keyword list and then hands
 * the ORIGINAL text to PDO. It no longer does: every statement goes through
 * ReadOnlySqlService, i.e. the same validator and read-only gateway as the
 * external MCP endpoint — one statement, validated as it will run, inside a
 * READ ONLY transaction on a session of its own.
 *
 * The tool keeps its name so existing conversations and saved prompts still
 * refer to something that exists.
 */
class SafeMySQLSelectTool extends Tool
{
    /**
     * @param \DoliDB $db     Dolibarr database handler
     * @param int     $userId Dolibarr user the queries run for
     */
    public function __construct(private $db, private int $userId)
    {
        parent::__construct(
            'mysql_select_query',
            'Run ONE read-only SQL query (SELECT or WITH ... SELECT) against the Dolibarr MySQL/MariaDB database to gather information. '
            . 'Joins, subqueries, aggregates and UNION are supported. Writes, DDL, SHOW/DESCRIBE, several statements in one call, '
            . 'and credential columns or tables (passwords, API keys, tokens, sessions, llx_const) are refused. '
            . 'A row limit is always applied (' . ReadOnlySqlService::DEFAULT_MAX_ROWS . ' rows): aggregate or narrow the query rather than paging. '
            . 'Write the values directly in the query as SQL literals: there are no bound parameters. '
            . 'Wrap identifiers that are MySQL reserved keywords in backticks (`order`, `group`, `key`, `value`...).'
        );
    }

    protected function properties(): array
    {
        return [
            new ToolProperty(
                name: 'query',
                type: PropertyType::STRING,
                description: 'A single SELECT statement, values written as literals. Example: SELECT s.nom, SUM(f.total_ht) AS ca FROM llx_facture f JOIN llx_societe s ON s.rowid = f.fk_soc WHERE f.fk_statut = 1 GROUP BY s.nom ORDER BY ca DESC',
                required: true
            ),
        ];
    }

    public function __invoke(string $query): string
    {
        $result = (new ReadOnlySqlService($this->db, $this->userId, 'chat'))->run($query);

        if (empty($result['success'])) {
            return (string) json_encode([
                'success' => false,
                'code' => $result['code'] ?? 'SQL_ERROR',
                'error' => $result['error'] ?? 'The query was refused.',
                'hint' => 'Only one read-only SELECT per call. Verify the table/column names (schema tool) and wrap reserved keywords in backticks.',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $payload = [
            'success' => true,
            'row_count' => $result['row_count'],
            'rows' => $result['rows'],
        ];
        if (!empty($result['truncated'])) {
            $payload['notice'] = 'Results were truncated by the server limit. Narrow the query or aggregate.';
        }

        return (string) json_encode(
            $payload,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );
    }
}
