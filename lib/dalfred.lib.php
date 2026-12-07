<?php
/**
 * Dalfred module library
 *
 * @package    Dalfred
 * @author     E-dem
 * @version    1.0.0
 * @license    GPL-3.0+
 */

/**
 * Prepare admin pages header tabs
 *
 * @return array Array of tabs
 */
function dalfred_admin_prepare_head()
{
    global $langs, $conf, $db;

    $langs->load("dalfred@dalfred");

    $h = 0;
    $head = array();

    // General setup tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/setup.php', 1);
    $head[$h][1] = $langs->trans("GeneralSetup");
    $head[$h][2] = 'general';
    $h++;

    // Branding tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/branding.php', 1);
    $head[$h][1] = $langs->trans("DalfredBrandingTab");
    $head[$h][2] = 'branding';
    $h++;

    // AI Configuration tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/ai_setup.php', 1);
    $head[$h][1] = $langs->trans("AIConfiguration");
    $head[$h][2] = 'ai';
    $h++;

    // Toolkit permissions tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/toolkit_permissions.php', 1);
    $head[$h][1] = $langs->trans("ToolkitPermissions");
    $head[$h][2] = 'toolkits';
    $h++;

    // Activity Log tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/activity_log.php', 1);
    $head[$h][1] = $langs->trans("ActivityLog");
    $head[$h][2] = 'activitylog';
    $h++;

    // Knowledge/Memory tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/knowledge.php', 1);
    $head[$h][1] = $langs->trans("KnowledgeMemory");
    $head[$h][2] = 'knowledge';
    $h++;

    // Token usage tab — LLM context observability
    $head[$h][0] = dol_buildpath('/dalfred/admin/usage_dashboard.php', 1);
    $head[$h][1] = $langs->trans("TokenUsageTab");
    $head[$h][2] = 'usage';
    $h++;

    // Maintenance tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/maintenance.php', 1);
    $head[$h][1] = $langs->trans("Maintenance");
    $head[$h][2] = 'maintenance';
    $h++;

    // Diagnostic tab — web stack & timeouts (helps tracking 504s)
    $head[$h][0] = dol_buildpath('/dalfred/admin/diagnostic.php', 1);
    $head[$h][1] = $langs->trans("Diagnostic");
    $head[$h][2] = 'diagnostic';
    $h++;

    // External MCP access tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/mcp_external.php', 1);
    $head[$h][1] = $langs->trans("DalfredMcpExternalTab");
    $head[$h][2] = 'mcpexternal';
    $h++;

    // MCP SQL access tab. Named "MCP SQL access", never just "SQL access":
    // Dalfred also has SQL tools inside the chat, and an admin must be able to
    // tell at a glance that this page governs the MCP surface only.
    $head[$h][0] = dol_buildpath('/dalfred/admin/sql_access.php', 1);
    $head[$h][1] = $langs->trans("DalfredSqlAccessTab");
    $head[$h][2] = 'sqlaccess';
    $h++;

    // MCP activity: the call log, the rate limit and the alert live together
    // because an administrator reading the log is exactly the person who then
    // wants to change the limit.
    $head[$h][0] = dol_buildpath('/dalfred/admin/mcp_activity.php', 1);
    $head[$h][1] = $langs->trans("DalfredMcpActivityTab");
    $head[$h][2] = 'mcpactivity';
    $h++;

    // About tab
    $head[$h][0] = dol_buildpath('/dalfred/admin/about.php', 1);
    $head[$h][1] = $langs->trans("About");
    $head[$h][2] = 'about';
    $h++;

    return $head;
}

/**
 * Get module version
 *
 * @return string Version string
 */
function dalfred_get_version()
{
    global $db;

    include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';
    include_once dol_buildpath('/dalfred/core/modules/modDalfred.class.php', 0);

    $mod = new modDalfred($db);
    return $mod->version;
}

/**
 * Build the translation table handed to the chat JavaScript.
 *
 * Shared by the widget (injected by the hook on every Dolibarr page) and by the
 * full-screen chat page, which used to inject nothing at all — every JS string
 * there fell back to its hardcoded French default whatever the user's language.
 *
 * @param  Translate $langs     already loaded with dalfred@dalfred
 * @param  string    $agentName the configured brand name
 * @return array<string,string>
 */
function dalfred_js_translations($langs, string $agentName): array
{
    return array(
        'widgetTitle' => $langs->transnoentities('WidgetTitle', $agentName),
        'online' => $langs->transnoentities('WidgetOnline'),
        'memory' => $langs->transnoentities('WidgetMemory'),
        'fullscreen' => $langs->transnoentities('WidgetFullscreen'),
        'reduce' => $langs->transnoentities('WidgetReduce'),
        'newConversation' => $langs->transnoentities('WidgetNewConversation'),
        'close' => $langs->transnoentities('WidgetClose'),
        'placeholder' => $langs->transnoentities('WidgetPlaceholder'),
        'send' => $langs->transnoentities('WidgetSend'),
        'welcomeTitle' => $langs->transnoentities('WidgetWelcomeTitle', $agentName),
        'welcomeIntro' => $langs->transnoentities('WidgetWelcomeIntro'),
        'helpSearch' => $langs->transnoentities('WidgetHelpSearch'),
        'helpAnalyze' => $langs->transnoentities('WidgetHelpAnalyze'),
        'helpCreate' => $langs->transnoentities('WidgetHelpCreate'),
        'helpQuestions' => $langs->transnoentities('WidgetHelpQuestions'),
        'tryExample' => $langs->transnoentities('WidgetTryExample'),
        'clearConfirm' => $langs->transnoentities('WidgetClearConfirm'),
        'errorCommunication' => $langs->transnoentities('ErrorGeneric'),
        'errorConnection' => $langs->transnoentities('ErrorNetwork'),
        'errorTimeout' => $langs->transnoentities('ChatErrorTimeout'),
        'errorAlreadyProcessing' => $langs->transnoentities('ChatErrorAlreadyProcessing'),
        'attachDropZone' => $langs->transnoentities('AttachDropZone'),
        'attachExpired' => $langs->transnoentities('AttachExpired'),
        'attachUnsupported' => $langs->transnoentities('AttachUnsupported'),
        'copied' => $langs->transnoentities('Copied'),
        'copyFailed' => $langs->transnoentities('CopyFailed'),
        'commandShared' => $langs->transnoentities('ChatCommandShared'),
        'externalImageBlocked' => $langs->transnoentities('ChatExternalImageBlocked'),
        'pendingActionsTitle' => $langs->transnoentities('ChatPendingActionsTitle'),
        'pendingActionsIntro' => $langs->transnoentities('ChatPendingActionsIntro'),
        'pendingActionsConfirm' => $langs->transnoentities('ChatPendingActionsConfirm'),
        'pendingActionsRefuse' => $langs->transnoentities('ChatPendingActionsRefuse'),
        'pendingActionsConfirmed' => $langs->transnoentities('ChatPendingActionsConfirmed'),
        'pendingActionsRefused' => $langs->transnoentities('ChatPendingActionsRefused'),
    );
}

/**
 * Collect the reasons of a failure into a list for setEventMessages().
 *
 * Dolibarr objects report a failure in $obj->error and/or $obj->errors, a
 * failed query in $db->lasterror(). The admin pages used to show a bare
 * "Error"; this returns the actual reasons, deduplicated, with a pointer to
 * the Dolibarr log when nothing was reported.
 *
 * @param  Translate          $langs  Languages
 * @param  string|null        $error  Main error message
 * @param  array<mixed>|null  $errors Additional error messages
 * @return string[]
 */
function dalfred_error_details($langs, $error = '', $errors = array()): array
{
    $details = array();
    foreach (array_merge(array($error), is_array($errors) ? $errors : array()) as $msg) {
        $msg = trim((string) $msg);
        if ($msg !== '' && !in_array($msg, $details, true)) {
            $details[] = $msg;
        }
    }
    if ($details === array()) {
        $details[] = $langs->trans('DalfredErrorSeeLog');
    }

    return $details;
}

/**
 * Store a new API key on a user, touching only the api_key column.
 *
 * User::update() rewrites the whole user record and refuses it for reasons
 * unrelated to the key (invalid e-mail with USER_MAIL_REQUIRED, a login with
 * a character now forbidden by MAIN_LOGIN_BADCHARUNAUTHORIZED, a linked
 * member or contact that fails to update, another module's trigger...).
 * The key is encrypted exactly as User::update() does from Dolibarr 17 to 23
 * (dolEncrypt with the 'dolibarr' seed), so the REST API and the user card
 * read it unchanged.
 *
 * @param  DoliDB $db       Database handler
 * @param  int    $userId   Target user id
 * @param  string $apiKey   Clear API key
 * @param  int    $actorId  User performing the change
 * @param  int    $entity   Current entity (users of entity 0 or $entity only)
 * @param  string $error    Set to the reason on failure
 * @return int              1 on success, -1 on failure
 */
function dalfred_store_user_api_key($db, $userId, $apiKey, $actorId, $entity, &$error = ''): int
{
    global $langs;

    if (is_object($langs)) {
        $langs->load('errors');
    }
    $error = '';
    if ((int) $userId <= 0 || (string) $apiKey === '') {
        $error = is_object($langs) ? $langs->trans('ErrorBadParameters') : 'Bad parameters';
        return -1;
    }
    if (!function_exists('dolEncrypt')) {
        require_once DOL_DOCUMENT_ROOT.'/core/lib/security.lib.php';
    }
    $stored = dolEncrypt((string) $apiKey, '', '', 'dolibarr');

    $sql = "UPDATE ".MAIN_DB_PREFIX."user";
    $sql .= " SET api_key = '".$db->escape($stored)."'";
    $sql .= ", fk_user_modif = ".((int) $actorId);
    $sql .= " WHERE rowid = ".((int) $userId);
    $sql .= " AND entity IN (0, ".((int) $entity).")";

    $resql = $db->query($sql);
    if (!$resql) {
        $error = $db->lasterror();
        dol_syslog('dalfred_store_user_api_key: '.$error, LOG_ERR);
        return -1;
    }
    if ($db->affected_rows($resql) < 1) {
        $error = is_object($langs) ? $langs->trans('ErrorRecordNotFound') : 'Record not found';
        dol_syslog('dalfred_store_user_api_key: user '.((int) $userId).' not found in entity '.((int) $entity), LOG_WARNING);
        return -1;
    }

    return 1;
}

/**
 * Anti-CSRF token the chat's JavaScript sends back with every state-changing
 * request. The AJAX endpoints do not renew the token (NOTOKENRENEWAL), so the
 * value to send is the session's current one.
 *
 * @return string
 */
function dalfred_csrf_token()
{
    $token = function_exists('currentToken') ? (string) currentToken() : '';

    return $token !== '' ? $token : (string) newToken();
}

/**
 * Is this request a POST carrying the session's anti-CSRF token?
 *
 * Checked by the module itself, in addition to main.inc.php, so the answer does
 * not depend on MAIN_SECURITY_CSRF_WITH_TOKEN or $dolibarr_nocsrfcheck.
 *
 * @param  bool $requirePost Refuse anything but a POST
 * @return bool
 */
function dalfred_check_token($requirePost = true)
{
    if ($requirePost && (empty($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'POST')) {
        return false;
    }
    $sent = (string) GETPOST('token', 'alpha');
    if ($sent === '' || $sent === 'notrequired') {
        return false;
    }
    $candidates = array(function_exists('currentToken') ? (string) currentToken() : '', (string) newToken());
    foreach ($candidates as $expected) {
        if ($expected !== '' && hash_equals($expected, $sent)) {
            return true;
        }
    }

    return false;
}

/**
 * Is this SVG a passive picture? Refuses anything that can run code or pull
 * an outside resource: script-like elements, event handler attributes,
 * javascript:/data: links, external references, entity declarations.
 *
 * The check is deliberately strict (a refused logo can be exported again as
 * PNG); the serving endpoint adds a Content-Security-Policy on top of it.
 *
 * @param string $content Raw SVG file content
 * @return bool
 */
function dalfred_svg_is_passive(string $content): bool
{
    if ($content === '' || stripos($content, '<svg') === false) {
        return false;
    }
    // Entity declarations can hide any of the patterns below.
    if (preg_match('/<!(DOCTYPE|ENTITY)\b/i', $content)) {
        return false;
    }
    $normalized = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $normalized = (string) preg_replace('/[\x00-\x20]+/', ' ', $normalized);

    $forbidden = array(
        '/<\s*(script|foreignObject|iframe|embed|object|handler|listener|set|animate\w*|use|image|audio|video|link|meta|style)\b/i',
        '/[\s"\'\/]on[a-z]+\s*=/i',
        '/(java|vb|live)\s*script\s*:/i',
        '/\b(href|src)\s*=\s*["\']?\s*(?!#)[^"\'\s>]/i',
        '/url\s*\(\s*["\']?\s*(?!#)[^)]/i',
        '/@import/i',
        '/<\?xml-stylesheet/i',
    );
    foreach ($forbidden as $pattern) {
        if (preg_match($pattern, $normalized)) {
            return false;
        }
    }

    return true;
}

