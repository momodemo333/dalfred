<?php

declare(strict_types=1);

namespace Dalfred\MCP;

/**
 * Loads the embedded dolibarr-mcp-server runtime into the current process.
 *
 * Shared by DirectMcpBridge (the chat's REST tools) and ReadOnlySqlService
 * (the chat's SQL tool and the Smart Queries), which both need the runtime's
 * classes: one loader, one conflict guard.
 */
class McpRuntimeLoader
{
    /**
     * Path of the runtime's Composer autoloader, or null when it is not there.
     */
    public static function autoloaderPath(): ?string
    {
        $path = dirname(__DIR__, 2) . '/dolibarr-mcp-server/vendor/autoload.php';

        return file_exists($path) ? $path : null;
    }

    /**
     * Require the runtime autoloader once, refusing with a readable message
     * when another module already loaded an incompatible copy of a key type
     * (which would otherwise end in an uncatchable PHP fatal error).
     *
     * @return bool false when the runtime is not installed
     *
     * @throws \RuntimeException on a dependency conflict
     */
    public static function ensureLoaded(): bool
    {
        static $loaded = false;
        if ($loaded) {
            return true;
        }

        $autoloader = self::autoloaderPath();
        if ($autoloader === null) {
            return false;
        }

        if (!class_exists(\DolibarrMcp\Bootstrap::class, false)) {
            $guard = dirname(__DIR__, 2) . '/lib/dalfred_runtime.php';
            $guarded = \defined('DOL_DOCUMENT_ROOT') && \is_file($guard);
            if ($guarded) {
                require_once $guard;
                self::refuseOnConflict(\dalfred_runtime_conflicts(\dalfred_runtime_package_dir($autoloader), false));
            }
            require_once $autoloader;
            if ($guarded) {
                self::refuseOnConflict(\dalfred_runtime_conflicts(\dalfred_runtime_package_dir($autoloader), true));
            }
        }

        $loaded = true;

        return true;
    }

    /**
     * @param array<int, array{type: string, file: string}> $conflicts
     */
    private static function refuseOnConflict(array $conflicts): void
    {
        if ($conflicts === []) {
            return;
        }
        $message = \dalfred_runtime_conflict_message($conflicts[0]);
        \dalfred_runtime_record_error($message, $conflicts[0]['file']);
        if (\function_exists('dol_syslog')) {
            \dol_syslog('[DALFRED] ERROR ' . $message, LOG_ERR);
        }
        throw new \RuntimeException($message);
    }
}
