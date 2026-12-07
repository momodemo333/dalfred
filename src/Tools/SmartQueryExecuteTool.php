<?php

declare(strict_types=1);

namespace Dalfred\Tools;

use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\Tool;
use NeuronAI\Tools\ToolProperty;

class SmartQueryExecuteTool extends Tool
{
    protected \DoliDB $db;
    protected int $userId;
    protected int $entityId;

    public function __construct(\DoliDB $db, int $userId, int $entityId = 1)
    {
        parent::__construct(
            name: 'smart_query_execute',
            description: 'Exécuter une requête Smart Query sauvegardée par son ID. Fournir les valeurs des paramètres si la requête en contient.',
        );

        $this->db = $db;
        $this->userId = $userId;
        $this->entityId = $entityId;
    }

    public function properties(): array
    {
        return [
            ToolProperty::make(
                name: 'query_id',
                type: PropertyType::INTEGER,
                description: 'ID de la Smart Query à exécuter',
                required: true,
            ),
            ToolProperty::make(
                name: 'parameters',
                type: PropertyType::STRING,
                description: 'JSON des valeurs des paramètres : {"date_start":"2025-01-01","min_amount":"1000"}',
                required: false,
            ),
            ToolProperty::make(
                name: 'limit',
                type: PropertyType::INTEGER,
                description: 'Nombre max de lignes (défaut: 50, max: 5000)',
                required: false,
            ),
        ];
    }

    public function __invoke(int $query_id, ?string $parameters = null, ?int $limit = null): string
    {
        $limit = min($limit ?? 50, 5000);

        // Fetch the query
        $sql = "SELECT rowid, fk_user, title, sql_query, parameters, scope"
            . " FROM " . MAIN_DB_PREFIX . "dalfred_smart_queries"
            . " WHERE rowid = " . (int) $query_id
            . " AND entity = " . (int) $this->entityId
            . " AND (fk_user = " . (int) $this->userId . " OR scope = 'shared')";

        $resql = $this->db->query($sql);
        if (!$resql || $this->db->num_rows($resql) == 0) {
            return json_encode([
                'success' => false,
                'error' => 'Requête non trouvée ou accès refusé.',
            ], JSON_UNESCAPED_UNICODE);
        }

        $queryObj = $this->db->fetch_object($resql);
        $sqlQuery = $queryObj->sql_query;

        // Substitute parameters
        $paramValues = [];
        if ($parameters) {
            $paramValues = json_decode($parameters, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return json_encode([
                    'success' => false,
                    'error' => 'JSON des paramètres invalide: ' . json_last_error_msg(),
                ], JSON_UNESCAPED_UNICODE);
            }
        }

        // Replace {{param_name}} with escaped and quoted values for SQL injection protection
        $sqlQuery = preg_replace_callback('/\{\{(\w+)\}\}/', function ($matches) use ($paramValues) {
            $paramName = $matches[1];
            if (isset($paramValues[$paramName])) {
                return "'" . $this->db->escape($paramValues[$paramName]) . "'";
            }
            return $matches[0]; // Leave unchanged if not provided
        }, $sqlQuery);

        // Check for remaining unsubstituted parameters
        if (preg_match('/\{\{(\w+)\}\}/', $sqlQuery, $remaining)) {
            return json_encode([
                'success' => false,
                'error' => "Paramètre manquant : {$remaining[1]}. Fournis les valeurs des paramètres.",
            ], JSON_UNESCAPED_UNICODE);
        }

        // Validate (after substitution) and run on the read-only gateway.
        $limit = max(1, min($limit, \Dalfred\Service\ReadOnlySqlService::HARD_MAX_ROWS));
        $startTime = microtime(true);
        $outcome = (new \Dalfred\Service\ReadOnlySqlService($this->db, (int) $this->userId, 'smartquery'))
            ->run($sqlQuery, $limit);
        $executionTime = round(microtime(true) - $startTime, 3);

        if (empty($outcome['success'])) {
            dol_syslog("SmartQuery execute refused or failed for id=$query_id: " . ($outcome['code'] ?? ''), LOG_WARNING);
            return json_encode([
                'success' => false,
                'error' => 'Requête refusée ou en erreur : ' . ($outcome['error'] ?? ''),
            ], JSON_UNESCAPED_UNICODE);
        }

        $rows = $outcome['rows'];
        $columns = $outcome['columns'];
        $rowCount = $outcome['row_count'];

        // Update execution stats
        $this->db->query(
            "UPDATE " . MAIN_DB_PREFIX . "dalfred_smart_queries"
            . " SET execution_count = execution_count + 1, last_execution = NOW()"
            . " WHERE rowid = " . (int) $query_id
        );

        // Format result
        $totalRows = $rowCount;
        $result = [
            'success' => true,
            'query_title' => $queryObj->title,
            'query_id' => (int) $query_id,
            'columns' => array_values($columns),
            'row_count' => $rowCount,
            'total_rows' => $totalRows,
            'execution_time' => $executionTime . 's',
            'rows' => $rows,
        ];

        // Truncate if too large
        $json = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            return json_encode(['success' => false, 'error' => 'Failed to encode query result: ' . json_last_error_msg()]);
        }
        if (strlen($json) > 8000) {
            // Reduce rows to fit
            $maxRows = max(10, (int) ($rowCount * 8000 / strlen($json)));
            $result['rows'] = array_slice($rows, 0, $maxRows);
            $result['row_count'] = $maxRows;
            $result['truncated'] = true;
            $result['message'] = "Résultats tronqués à {$maxRows} lignes. Total : {$totalRows}. Utilise la page Smart Queries pour voir tous les résultats.";
        }

        $encoded = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($encoded === false) {
            return json_encode(['success' => false, 'error' => 'Failed to encode query result: ' . json_last_error_msg()]);
        }
        return $encoded;
    }

    protected function validateSQL(string $sql): array
    {
        // Same validator as the execution path: one read-only statement,
        // credential columns and tables refused.
        return (new \Dalfred\Service\ReadOnlySqlService($this->db, (int) $this->userId, 'smartquery'))->check($sql);
    }
}
