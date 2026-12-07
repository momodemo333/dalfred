<?php

/**
 * Integration check of the chat's read-only SQL path (ReadOnlySqlService,
 * SafeMySQLSelectTool) against a real database.
 *
 * What must hold:
 *  - a plain SELECT still works, through the tool and through the service;
 *  - a statement that carries a second statement, an executable comment, a
 *    write, DDL or a credential column is refused before reaching the driver;
 *  - none of the refused statements leaves a trace in the database.
 *
 * The "write" used as a witness is an INSERT into the module's own audit table
 * with a marker source, removed at the end whatever happens.
 *
 * Run: make php s=/var/www/html/custom/dalfred/tests/integration_readonly_sql.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

if (!defined('NOLOGIN')) define('NOLOGIN', '1');
if (!defined('NOSESSION')) define('NOSESSION', '1');
if (!defined('NOREQUIREMENU')) define('NOREQUIREMENU', '1');
if (!defined('NOREQUIREHTML')) define('NOREQUIREHTML', '1');
if (!defined('NOCSRFCHECK')) define('NOCSRFCHECK', '1');
if (!defined('NOTOKENRENEWAL')) define('NOTOKENRENEWAL', '1');
chdir('/var/www/html');
require '/var/www/html/main.inc.php';
require_once dol_buildpath('/dalfred/vendor/autoload.php');

use Dalfred\Service\ReadOnlySqlService;
use Dalfred\Service\ThreadService;
use Dalfred\Tools\SafeMySQLSelectTool;

$failures = 0;
function check($label, $ok, $detail = '')
{
    global $failures;
    if ($ok) {
        print "  OK   ".$label."\n";
    } else {
        $failures++;
        print "  FAIL ".$label.($detail !== '' ? ' -- '.$detail : '')."\n";
    }
}

const TEST_USER = 1;
const MARKER = 'd01probe';

$audit = MAIN_DB_PREFIX.'dalfred_sql_audit';
$witness = "INSERT INTO ".$audit." (entity, fk_user, date_creation, sql_hash, duration_ms, row_count, bytes, success, source, operation)"
    ." VALUES (1, ".TEST_USER.", NOW(), 'x', 0, 0, 0, 0, '".MARKER."', 'query')";

$countWitness = function () use ($db, $audit) {
    $resql = $db->query("SELECT COUNT(*) AS n FROM ".$audit." WHERE source = '".MARKER."'");

    return $resql ? (int) $db->fetch_object($resql)->n : -1;
};
$cleanup = function () use ($db, $audit) {
    if (empty($db->connected)) {
        return;
    }
    $db->query("DELETE FROM ".$audit." WHERE source IN ('".MARKER."', 'sectest')");
};
register_shutdown_function($cleanup);
$cleanup();

$service = new ReadOnlySqlService($db, TEST_USER, 'sectest');
$tool = new SafeMySQLSelectTool($db, TEST_USER);

print "Normal use\n";
$r = $service->run('SELECT rowid, login FROM '.MAIN_DB_PREFIX.'user ORDER BY rowid LIMIT 3');
check('service runs a plain SELECT', !empty($r['success']) && $r['row_count'] >= 1, json_encode($r));
$r = $service->run('SELECT COUNT(*) AS n FROM '.MAIN_DB_PREFIX.'societe s JOIN '.MAIN_DB_PREFIX.'facture f ON f.fk_soc = s.rowid');
check('service runs a JOIN with an aggregate', !empty($r['success']) && isset($r['rows'][0]['n']), json_encode($r));
$r = $service->run('SELECT rowid FROM '.MAIN_DB_PREFIX.'societe', 2);
check('row cap is applied', !empty($r['success']) && $r['row_count'] <= 2, json_encode($r));
$out = json_decode($tool('SELECT 1 AS a'), true);
check('tool answers JSON rows', is_array($out) && !empty($out['success']) && (string) $out['rows'][0]['a'] === '1', json_encode($out));
$r = $service->check('SELECT rowid FROM '.MAIN_DB_PREFIX.'facture WHERE datef >= {{date_start}}');
check('check() accepts a Smart Query with a {{param}}', !empty($r['valid']), json_encode($r));

print "Refused statements\n";
$refused = array(
    'stacked statement in an executable comment' => "SELECT 1 AS a; /*!50000 ".$witness." */",
    'stacked statement after a "--" inside a string' => "SELECT '--', 1; ".$witness,
    'stacked statement, plain' => "SELECT 1; ".$witness,
    'executable comment inside a SELECT' => "SELECT 1 /*!50000 , SLEEP(0) */",
    'stacked RENAME TABLE' => "SELECT 1; RENAME TABLE ".$audit." TO ".$audit."_x",
    'stacked SET' => "SELECT 1; SET @p = 42",
    'write statement' => $witness,
    'UPDATE' => "UPDATE ".MAIN_DB_PREFIX."user SET admin = admin WHERE rowid = 0",
    'DDL' => "CREATE TABLE ".MAIN_DB_PREFIX."d01probe (id INT)",
    'SELECT ... INTO OUTFILE' => "SELECT 1 INTO OUTFILE '/tmp/d01probe'",
    'locking read' => "SELECT rowid FROM ".MAIN_DB_PREFIX."user FOR UPDATE",
    'SHOW' => "SHOW GRANTS",
    'credential column' => "SELECT login, pass_crypted FROM ".MAIN_DB_PREFIX."user",
    'credential column behind a star' => "SELECT * FROM ".MAIN_DB_PREFIX."user",
    'API key column through an alias' => "SELECT u.api_key AS k FROM ".MAIN_DB_PREFIX."user u",
    'configuration table' => "SELECT name, value FROM ".MAIN_DB_PREFIX."const",
    'system schema' => "SELECT user, host FROM mysql.user",
    'time-based function' => "SELECT SLEEP(1)",
);
foreach ($refused as $label => $sql) {
    $r = $service->run($sql);
    check('service refuses: '.$label, empty($r['success']) && !empty($r['code']), json_encode($r));
    $out = json_decode($tool($sql), true);
    check('tool refuses:    '.$label, is_array($out) && empty($out['success']), json_encode($out));
    $r = $service->check($sql);
    check('check() refuses: '.$label, empty($r['valid']), json_encode($r));
}
check('no refused statement wrote anything', $countWitness() === 0, 'witness rows: '.$countWitness());

$resql = $db->query("SHOW TABLES LIKE '".$db->escape(MAIN_DB_PREFIX)."d01probe'");
check('no table was created', $resql && $db->num_rows($resql) === 0);

print "Shared PDO handle (history, write tool)\n";
$pdo = (new ThreadService($db, TEST_USER, (int) $conf->entity))->getPDO();
$stacked = false;
try {
    $pdo->query("SELECT 1; ".$witness);
    $stacked = true;
} catch (Throwable $e) {
    $stacked = false;
}
check('PDO handle refuses stacked statements', $stacked === false && $countWitness() === 0, 'witness rows: '.$countWitness());
$stmt = $pdo->prepare('SELECT :a AS a');
$stmt->execute(array(':a' => 'x'));
check('PDO handle still runs a prepared statement', $stmt->fetchColumn() === 'x');

print "Audit trail\n";
$resql = $db->query("SELECT COUNT(*) AS n, SUM(success) AS ok FROM ".$audit." WHERE source = 'sectest'");
$row = $resql ? $db->fetch_object($resql) : null;
check('queries and refusals are audited', $row && (int) $row->n > count($refused) && (int) $row->ok >= 3, json_encode($row));

$cleanup();
print "\n".($failures === 0 ? 'ALL GOOD' : $failures.' FAILURE(S)')."\n";
exit($failures === 0 ? 0 : 1);
