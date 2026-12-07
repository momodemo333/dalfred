<?php

/**
 * Integration check of the confirmation required before a write tool runs
 * (WriteConfirmationService + SafeToolWrapper) against a real database.
 *
 * What must hold:
 *  - a write tool called without the user's confirmation does not run;
 *  - once the user confirmed, the same call runs exactly once;
 *  - a call with other arguments, on another thread or by another user does
 *    not benefit from that confirmation;
 *  - a new message that is not a confirmation voids what was waiting;
 *  - read tools are never held back.
 *
 * Run: make php s=/var/www/html/custom/dalfred/tests/integration_write_confirmation.php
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

use Dalfred\Service\WriteConfirmationService;
use Dalfred\Tools\SafeToolWrapper;
use Dalfred\Tools\ToolCallHistory;
use NeuronAI\Tools\PropertyType;
use NeuronAI\Tools\Tool;
use NeuronAI\Tools\ToolProperty;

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

const THREAD = 'thread_test_confirmation';
const OTHER_THREAD = 'thread_test_confirmation_b';
const USER_A = 1;
const USER_B = 999999;

$table = MAIN_DB_PREFIX.'dalfred_pending_action';
$cleanup = function () use ($db, $table) {
    if (empty($db->connected)) {
        return;
    }
    $db->query("DELETE FROM ".$table." WHERE thread_id IN ('".THREAD."', '".OTHER_THREAD."')");
};
register_shutdown_function($cleanup);
$cleanup();

$executions = 0;
$makeTool = function (string $name) use (&$executions): Tool {
    return Tool::make($name, 'test tool')
        ->addProperty(new ToolProperty('object', PropertyType::STRING, 'object', true))
        ->addProperty(new ToolProperty('id', PropertyType::INTEGER, 'id', false))
        ->setCallable(function (string $object, ?int $id = null) use (&$executions): string {
            $executions++;

            return '{"success":true}';
        });
};
$thread = THREAD;
$service = function (int $userId) use ($db, $conf, &$thread): WriteConfirmationService {
    $s = new WriteConfirmationService($db, $userId, (int) $conf->entity, function () use (&$thread) {
        return $thread;
    });
    $s->gateMcpTools(['dolibarr_delete', 'dolibarr_get', 'some_future_tool']);

    return $s;
};
$call = function (string $tool, array $args, int $userId = USER_A) use ($makeTool, $service): array {
    $wrapped = SafeToolWrapper::wrap($makeTool($tool), new ToolCallHistory(), $service($userId));
    $wrapped->setInputs($args);
    $wrapped->execute();

    return (array) json_decode($wrapped->getResult(), true);
};

print "Which tools are held back\n";
$s = $service(USER_A);
check('a write tool needs a confirmation', $s->requiresConfirmation('dolibarr_delete'));
check('an unknown MCP tool needs a confirmation', $s->requiresConfirmation('some_future_tool'));
check('the SQL write tool needs a confirmation', $s->requiresConfirmation('mysql_write_query'));
check('a read tool does not', !$s->requiresConfirmation('dolibarr_get'));
check('a tool of the module itself does not', !$s->requiresConfirmation('knowledge_save'));

print "Without confirmation\n";
$out = $call('dolibarr_delete', ['object' => 'invoices', 'id' => 42]);
check('the write tool did not run', $executions === 0 && ($out['status'] ?? '') === 'confirmation_required', json_encode($out));
$out = $call('dolibarr_delete', ['object' => 'invoices', 'id' => 42]);
check('calling it again does not run it either', $executions === 0 && ($out['executed'] ?? null) === false);
$pending = $s->listPending(THREAD);
check('the call is recorded once, with its arguments', count($pending) === 1 && $pending[0]['tool'] === 'dolibarr_delete' && strpos($pending[0]['arguments'], '42') !== false, json_encode($pending));
$out = $call('dolibarr_get', ['object' => 'invoices', 'id' => 42]);
check('a read tool runs without confirmation', $executions === 1 && !empty($out['success']), json_encode($out));
$executions = 0;

print "After the user confirmed\n";
$approved = $s->approvePending(THREAD);
check('the confirmation returns the recorded call', count($approved) === 1 && $approved[0]['tool'] === 'dolibarr_delete');
$out = $call('dolibarr_delete', ['object' => 'invoices', 'id' => 43]);
check('other arguments are not covered', $executions === 0 && ($out['status'] ?? '') === 'confirmation_required', json_encode($out));
$out = $call('dolibarr_delete', ['object' => 'invoices', 'id' => 42], USER_B);
check('another user is not covered', $executions === 0 && ($out['status'] ?? '') === 'confirmation_required');
$thread = OTHER_THREAD;
$out = $call('dolibarr_delete', ['object' => 'invoices', 'id' => 42]);
check('another conversation is not covered', $executions === 0 && ($out['status'] ?? '') === 'confirmation_required');
$thread = THREAD;
$out = $call('dolibarr_delete', ['id' => 42, 'object' => 'invoices']);
check('the confirmed call runs (argument order is irrelevant)', $executions === 1 && !empty($out['success']), json_encode($out));
$out = $call('dolibarr_delete', ['object' => 'invoices', 'id' => 42]);
check('a confirmation is used once', $executions === 1 && ($out['status'] ?? '') === 'confirmation_required', json_encode($out));

print "A new message voids what was waiting\n";
$s->approvePending(THREAD);
$s->closeOpen(THREAD);
$out = $call('dolibarr_delete', ['object' => 'invoices', 'id' => 42]);
check('an approval left unused does not survive the next message', $executions === 1 && ($out['status'] ?? '') === 'confirmation_required');
$s->closeOpen(THREAD, 'refused');
check('a refusal leaves nothing pending', $s->listPending(THREAD) === array());
check('nothing to approve after a refusal', $s->approvePending(THREAD) === array());

print "Confirmation message\n";
$msg = WriteConfirmationService::confirmationMessage(array(array('tool' => 'dolibarr_delete', 'arguments' => '{"id":42,"object":"invoices"}')), 'Confirmed:');
check('it is built from the recorded calls', strpos($msg, '"tool": "dolibarr_delete"') !== false && strpos($msg, '"id":42') !== false, $msg);

$cleanup();
print "\n".($failures === 0 ? 'ALL GOOD' : $failures.' FAILURE(S)')."\n";
exit($failures === 0 ? 0 : 1);
