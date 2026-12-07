<?php

declare(strict_types=1);

namespace Dalfred\Service;

/**
 * Human confirmation before any write tool runs.
 *
 * The agent reads text it does not control (third-party names, notes, received
 * documents, attachments). Asking the model to "confirm with the user first"
 * is only an instruction, and an instruction is exactly what such text can
 * override. So the confirmation is enforced here, on the server:
 *
 *  1. a write tool called without a matching approval is NOT executed; the
 *     call (tool + arguments) is recorded as pending and the model is told so;
 *  2. the interface — not the model — shows the recorded call to the user,
 *     with Confirm / Refuse buttons;
 *  3. Confirm is an authenticated request (session + anti-CSRF token) that
 *     approves the pending calls of the thread; the same call, with the same
 *     arguments, then runs once.
 *
 * What the user approves is what was recorded, byte for byte: a call with
 * different arguments is a new pending action.
 */
class WriteConfirmationService
{
    /** MCP tools that only read: they never need a confirmation. */
    private const READ_ONLY_TOOLS = [
        'dolibarr_list',
        'dolibarr_get',
        'dolibarr_get_contacts',
        'dolibarr_documents_list',
        'dolibarr_documents_download',
        'dolibarr_api_explorer',
        'dolibarr_environment',
        'dolibarr_sql_query',
        'dolibarr_sql_schema',
        // Writes a file in the user's own Dalfred download area, not in
        // Dolibarr's business data.
        'dolibarr_files_create',
    ];

    /** The chat's SQL write tool (only offered when an admin granted it). */
    private const SQL_WRITE_TOOL = 'mysql_write_query';

    /** An approval not used within this delay is void. */
    private const APPROVAL_TTL_SECONDS = 900;

    private const ARGS_PREVIEW_LIMIT = 4000;

    /** @var \DoliDB|object */
    private $db;

    private int $userId;

    private int $entityId;

    /** @var array<string, true> */
    private array $gatedTools = [];

    /** @var callable(): ?string */
    private $threadIdProvider;

    /**
     * @param \DoliDB|object     $db
     * @param callable(): ?string $threadIdProvider Current thread id, resolved at call time
     */
    public function __construct($db, int $userId, int $entityId, ?callable $threadIdProvider = null)
    {
        $this->db = $db;
        $this->userId = $userId;
        $this->entityId = $entityId;
        $this->threadIdProvider = $threadIdProvider ?? static fn (): ?string => null;
    }

    /**
     * Is the confirmation switched on for this instance? On unless an
     * administrator turned it off (DALFRED_WRITE_CONFIRMATION = 0).
     */
    public static function isEnabled(): bool
    {
        if (!\function_exists('getDolGlobalString')) {
            return true;
        }

        return \getDolGlobalString('DALFRED_WRITE_CONFIRMATION', '1') !== '0';
    }

    /**
     * Declare the tools that come from the MCP bridge. Every one of them is
     * treated as a write unless it is a known read: a tool added later, or by
     * another module's extension, is confirmed by default.
     *
     * @param string[] $toolNames
     */
    public function gateMcpTools(array $toolNames): void
    {
        foreach ($toolNames as $name) {
            if (!in_array($name, self::READ_ONLY_TOOLS, true)) {
                $this->gatedTools[$name] = true;
            }
        }
    }

    public function requiresConfirmation(string $toolName): bool
    {
        return $toolName === self::SQL_WRITE_TOOL || isset($this->gatedTools[$toolName]);
    }

    /**
     * Called just before a write tool runs.
     *
     * @param array<string|int, mixed> $inputs Arguments of the call
     *
     * @return string|null null when the call may run now (an approval was
     *                     consumed); otherwise the JSON answer to give the model
     */
    public function authorize(string $toolName, array $inputs): ?string
    {
        $threadId = (string) (($this->threadIdProvider)() ?? '');
        $json = self::canonicalJson($inputs);
        $hash = hash('sha256', $toolName . "\n" . $json);
        $table = MAIN_DB_PREFIX . 'dalfred_pending_action';
        $scope = ' WHERE fk_user = ' . $this->userId . ' AND entity = ' . $this->entityId
            . " AND thread_id = '" . $this->db->escape($threadId) . "'"
            . " AND tool_name = '" . $this->db->escape($toolName) . "'"
            . " AND args_hash = '" . $this->db->escape($hash) . "'";

        $resql = $this->db->query(
            'SELECT rowid FROM ' . $table . $scope . " AND status = 'approved'"
            . " AND date_decision >= '" . $this->db->escape(date('Y-m-d H:i:s', time() - self::APPROVAL_TTL_SECONDS)) . "'"
            . ' ORDER BY rowid ASC LIMIT 1'
        );
        if ($resql === false) {
            // No table, no proof of consent: fail closed.
            return $this->denial('The confirmation store is unavailable, so this action cannot be executed. Tell the user to contact their administrator (Dalfred setup > Maintenance).');
        }
        $row = $this->db->fetch_object($resql);
        if ($row) {
            // One approval, one execution.
            $this->db->query('UPDATE ' . $table . " SET status = 'executed' WHERE rowid = " . ((int) $row->rowid) . " AND status = 'approved'");

            return null;
        }

        $resql = $this->db->query('SELECT rowid FROM ' . $table . $scope . " AND status = 'pending' LIMIT 1");
        if ($resql && !$this->db->fetch_object($resql)) {
            $this->db->query(
                'INSERT INTO ' . $table . ' (entity, fk_user, thread_id, tool_name, args_hash, args_json, status, date_creation) VALUES ('
                . $this->entityId . ', ' . $this->userId . ", '" . $this->db->escape($threadId) . "', '"
                . $this->db->escape($toolName) . "', '" . $this->db->escape($hash) . "', '" . $this->db->escape($json) . "', 'pending', '"
                . $this->db->escape(date('Y-m-d H:i:s')) . "')"
            );
        }

        return $this->denial(
            'This action has NOT been executed. It changes data, so it needs the user\'s explicit confirmation, '
            . 'which only the user can give with the Confirm button the interface is now showing them. '
            . 'Stop calling tools. In one or two sentences, tell the user what you are about to do and that they must confirm it with the button. '
            . 'Do not call this tool again until the user\'s message says the action is confirmed; then call it with exactly the same arguments.'
        );
    }

    /**
     * Pending actions of a thread, for the interface.
     *
     * @return array<int, array{id: int, tool: string, arguments: string}>
     */
    public function listPending(string $threadId): array
    {
        $resql = $this->db->query(
            'SELECT rowid, tool_name, args_json FROM ' . MAIN_DB_PREFIX . 'dalfred_pending_action'
            . ' WHERE fk_user = ' . $this->userId . ' AND entity = ' . $this->entityId
            . " AND thread_id = '" . $this->db->escape($threadId) . "' AND status = 'pending' ORDER BY rowid ASC"
        );
        $actions = [];
        if ($resql) {
            while ($row = $this->db->fetch_object($resql)) {
                $actions[] = [
                    'id' => (int) $row->rowid,
                    'tool' => (string) $row->tool_name,
                    'arguments' => self::preview((string) $row->args_json),
                ];
            }
        }

        return $actions;
    }

    /**
     * The user confirmed: approve every pending action of the thread.
     *
     * @return array<int, array{tool: string, arguments: string}> the approved calls
     */
    public function approvePending(string $threadId): array
    {
        $table = MAIN_DB_PREFIX . 'dalfred_pending_action';
        $where = ' WHERE fk_user = ' . $this->userId . ' AND entity = ' . $this->entityId
            . " AND thread_id = '" . $this->db->escape($threadId) . "' AND status = 'pending'";

        // Housekeeping: decided actions are only kept for a month.
        $this->db->query(
            'DELETE FROM ' . $table . " WHERE status <> 'pending' AND date_creation < '"
            . $this->db->escape(date('Y-m-d H:i:s', time() - 30 * 86400)) . "'"
        );

        $approved = [];
        $resql = $this->db->query('SELECT rowid, tool_name, args_json FROM ' . $table . $where . ' ORDER BY rowid ASC');
        if (!$resql) {
            return [];
        }
        $ids = [];
        while ($row = $this->db->fetch_object($resql)) {
            $ids[] = (int) $row->rowid;
            $approved[] = ['tool' => (string) $row->tool_name, 'arguments' => (string) $row->args_json];
        }
        if ($ids !== []) {
            $this->db->query(
                'UPDATE ' . $table . " SET status = 'approved', date_decision = '" . $this->db->escape(date('Y-m-d H:i:s')) . "'"
                . ' WHERE rowid IN (' . implode(',', $ids) . ") AND status = 'pending'"
            );
        }

        return $approved;
    }

    /**
     * Close whatever is still open on a thread: the user refused, or moved on
     * to another message without confirming.
     *
     * @param bool $includeApproved also void approvals that were never used
     */
    public function closeOpen(string $threadId, string $status = 'expired', bool $includeApproved = true): void
    {
        $status = $status === 'refused' ? 'refused' : 'expired';
        $this->db->query(
            'UPDATE ' . MAIN_DB_PREFIX . "dalfred_pending_action SET status = '" . $status . "', date_decision = '"
            . $this->db->escape(date('Y-m-d H:i:s')) . "'"
            . ' WHERE fk_user = ' . $this->userId . ' AND entity = ' . $this->entityId
            . " AND thread_id = '" . $this->db->escape($threadId) . "'"
            . ' AND status IN (' . ($includeApproved ? "'pending', 'approved'" : "'pending'") . ')'
        );
    }

    /**
     * The user message that carries a confirmation into the conversation. It is
     * built here from the recorded calls, never from text the browser sent.
     *
     * @param array<int, array{tool: string, arguments: string}> $approved
     */
    public static function confirmationMessage(array $approved, string $intro): string
    {
        $lines = [$intro, ''];
        foreach ($approved as $call) {
            $lines[] = '```json';
            $lines[] = '{"tool": ' . json_encode($call['tool']) . ', "arguments": ' . $call['arguments'] . '}';
            $lines[] = '```';
        }

        return implode("\n", $lines);
    }

    /**
     * Stable JSON of the arguments: same call, same text, whatever the order
     * the model listed the keys in. Null values are dropped (an omitted
     * optional argument and an explicit null are the same call).
     *
     * @param array<string|int, mixed> $inputs
     */
    public static function canonicalJson(array $inputs): string
    {
        $encoded = json_encode(self::normalize($inputs), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return $encoded === false ? '{}' : $encoded;
    }

    /**
     * @param mixed $value
     *
     * @return mixed
     */
    private static function normalize($value)
    {
        if (!is_array($value)) {
            return $value;
        }
        $isList = array_keys($value) === range(0, count($value) - 1);
        $out = [];
        foreach ($value as $k => $v) {
            if ($v === null && !$isList) {
                continue;
            }
            $out[$k] = self::normalize($v);
        }
        if (!$isList) {
            ksort($out);
            if ($out === []) {
                return new \stdClass();
            }
        }

        return $out;
    }

    private static function preview(string $json): string
    {
        $decoded = json_decode($json, true);
        $pretty = is_array($decoded)
            ? (string) json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            : $json;
        if (strlen($pretty) > self::ARGS_PREVIEW_LIMIT) {
            $pretty = substr($pretty, 0, self::ARGS_PREVIEW_LIMIT) . "\n…";
        }

        return $pretty;
    }

    private function denial(string $message): string
    {
        return (string) json_encode([
            'success' => false,
            'status' => 'confirmation_required',
            'executed' => false,
            'message' => $message,
        ], JSON_UNESCAPED_UNICODE);
    }
}
