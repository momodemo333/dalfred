<?php
/**
 * dalfred_error_details() and dalfred_store_user_api_key() (lib/dalfred.lib.php).
 *
 * Standalone script: Dolibarr is stubbed (no database needed).
 * Run: php tests/AdminErrorDetailsTest.php
 */

declare(strict_types=1);

define('MAIN_DB_PREFIX', 'llx_');
define('DOL_DOCUMENT_ROOT', '/nonexistent');

$GLOBALS['syslog'] = array();
function dol_syslog($msg, $level = 0) { $GLOBALS['syslog'][] = $msg; }
function dolEncrypt($chain, $key = '', $ciphering = '', $forceseed = '') { return 'dolcrypt:AES-256-CTR:'.$forceseed.':'.strrev((string) $chain); }

final class StubLangs
{
    public array $loaded = array();
    public function trans($key, $p1 = '') { return $p1 === '' ? '['.$key.']' : '['.$key.':'.$p1.']'; }
    public function load($domain) { $this->loaded[] = $domain; return 1; }
}

final class StubDb
{
    public array $queries = array();
    public $result = true;
    public int $affected = 1;
    public string $lastError = '';
    public function escape($s) { return addslashes((string) $s); }
    public function query($sql) { $this->queries[] = $sql; return $this->result; }
    public function affected_rows($res) { return $this->affected; }
    public function lasterror() { return $this->lastError; }
}

$langs = new StubLangs();
require_once __DIR__.'/../lib/dalfred.lib.php';

$failures = 0;
function check(bool $cond, string $label): void
{
    global $failures;
    echo ($cond ? '  OK    ' : '  FAIL  ').$label."\n";
    if (!$cond) {
        $failures++;
    }
}

echo "=== dalfred_error_details ===\n";
check(dalfred_error_details($langs, 'Bad e-mail', array()) === array('Bad e-mail'), 'main error kept');
check(dalfred_error_details($langs, 'A', array('A', ' B ', '', null)) === array('A', 'B'), 'merged, trimmed, deduplicated, empties dropped');
check(dalfred_error_details($langs, '', 'not an array') === array('[DalfredErrorSeeLog]'), 'non-array errors tolerated');
check(dalfred_error_details($langs, null, null) === array('[DalfredErrorSeeLog]'), 'nothing reported: points to the log, never empty');

echo "\n=== dalfred_store_user_api_key: success ===\n";
$db = new StubDb();
$err = 'stale';
$r = dalfred_store_user_api_key($db, 42, 'secret-key', 7, 3, $err);
check($r === 1, 'returns 1');
check($err === '', 'error cleared');
check(count($db->queries) === 1, 'one query');
$sql = $db->queries[0];
check(strpos($sql, 'UPDATE llx_user SET api_key = ') === 0, 'touches llx_user.api_key only (UPDATE, no full rewrite)');
check(strpos($sql, "'dolcrypt:AES-256-CTR:dolibarr:".strrev('secret-key')."'") !== false, "encrypted like User::update() (dolEncrypt, seed 'dolibarr')");
check(strpos($sql, 'secret-key') === false, 'clear key never written');
check(strpos($sql, 'fk_user_modif = 7') !== false, 'records who changed it');
check(strpos($sql, 'WHERE rowid = 42 AND entity IN (0, 3)') !== false, 'limited to the user, in entity 0 or the current one');
check(!preg_match('/\b(email|login|lastname|statut|pass)\b/', $sql), 'no other user column written');

echo "\n=== dalfred_store_user_api_key: failures ===\n";
$db = new StubDb();
$db->result = false;
$db->lastError = 'Duplicate entry';
$r = dalfred_store_user_api_key($db, 42, 'k', 7, 1, $err);
check($r === -1 && $err === 'Duplicate entry', 'query failure: -1 with the database error');

$db = new StubDb();
$db->affected = 0;
$r = dalfred_store_user_api_key($db, 42, 'k', 7, 1, $err);
check($r === -1 && $err === '[ErrorRecordNotFound]', 'no row updated (other entity, deleted user): -1, record not found');

$db = new StubDb();
$r = dalfred_store_user_api_key($db, 0, 'k', 7, 1, $err);
check($r === -1 && $err === '[ErrorBadParameters]' && $db->queries === array(), 'bad user id: refused before any query');
$r = dalfred_store_user_api_key($db, 42, '', 7, 1, $err);
check($r === -1 && $db->queries === array(), 'empty key: refused (would erase the key)');
check(in_array('errors', $langs->loaded, true), 'errors.lang loaded for the core messages');

echo "\n".($failures === 0 ? "ALL TESTS PASSED\n" : "$failures FAILURE(S)\n");
exit($failures === 0 ? 0 : 1);
