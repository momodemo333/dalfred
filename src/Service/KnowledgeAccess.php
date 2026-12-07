<?php

declare(strict_types=1);

namespace Dalfred\Service;

/**
 * Who may modify or delete an entry of llx_dalfred_knowledge (memory entries
 * and slash commands).
 *
 * Reading is unchanged: one's own entries plus every shared entry of the
 * entity. Writing a SHARED entry is reserved to its author and to Dolibarr
 * administrators: a shared command becomes the message another user sends, and
 * shared memory is read by everybody's agent, so letting any user rewrite them
 * let one user put words in another user's assistant.
 */
final class KnowledgeAccess
{
    /**
     * Is this user a Dolibarr administrator?
     *
     * @param \DoliDB|object $db
     */
    public static function isAdmin($db, int $userId): bool
    {
        $resql = $db->query('SELECT admin FROM ' . MAIN_DB_PREFIX . 'user WHERE rowid = ' . $userId);
        if (!$resql) {
            return false;
        }
        $row = $db->fetch_object($resql);

        return $row !== null && $row !== false && (int) $row->admin === 1;
    }

    /**
     * SQL condition selecting the entries this user may modify or delete.
     *
     * @param string $alias Optional table alias, without the dot
     */
    public static function writeClause(int $userId, bool $isAdmin, string $alias = ''): string
    {
        $prefix = $alias !== '' ? $alias . '.' : '';
        $own = $prefix . 'fk_user = ' . $userId;

        return $isAdmin ? '(' . $own . ' OR ' . $prefix . "scope = 'shared')" : '(' . $own . ')';
    }

    /**
     * May this user modify or delete this entry?
     */
    public static function canWrite(int $ownerId, string $scope, int $userId, bool $isAdmin): bool
    {
        return $ownerId === $userId || ($isAdmin && $scope === 'shared');
    }
}
