<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Dalfred\Service\KnowledgeAccess;
use Dalfred\Tools\CommandDeleteTool;
use Dalfred\Tools\CommandUpdateTool;
use Dalfred\Tools\KnowledgeDeleteTool;
use Dalfred\Tools\KnowledgeUpdateTool;
use PHPUnit\Framework\TestCase;

if (!defined('MAIN_DB_PREFIX')) {
    define('MAIN_DB_PREFIX', 'llx_');
}

if (!class_exists('DoliDB', false)) {
    class DoliDB
    {
    }
}

/**
 * Minimal DoliDB double: answers the "is admin" lookup and the command lookup,
 * records every statement.
 */
final class KnowledgeAccessFakeDb extends DoliDB
{
    /** @var string[] */
    public array $queries = [];

    /** @var array<int, object>|null rows of the last SELECT */
    private ?array $rows = null;

    /**
     * @param array<int, int>   $admins  user id => admin flag
     * @param array<int, array> $entries rows of llx_dalfred_knowledge
     */
    public function __construct(private array $admins, private array $entries = [])
    {
    }

    public function escape(string $s): string
    {
        return addslashes($s);
    }

    public function query(string $sql)
    {
        $this->queries[] = $sql;
        $this->rows = null;
        if (preg_match('/SELECT admin FROM llx_user WHERE rowid = (\d+)/', $sql, $m)) {
            $this->rows = [(object) ['admin' => $this->admins[(int) $m[1]] ?? 0]];
        } elseif (preg_match("/FROM llx_dalfred_knowledge.*command_name = '([a-z0-9-]+)'/s", $sql, $m)) {
            $this->rows = [];
            foreach ($this->entries as $e) {
                if ($e['command_name'] === $m[1]) {
                    $this->rows[] = (object) $e;
                }
            }
        }

        return true;
    }

    public function num_rows($res): int
    {
        return $this->rows === null ? 0 : count($this->rows);
    }

    public function fetch_object($res)
    {
        return $this->rows ? array_shift($this->rows) : null;
    }

    public function affected_rows($res): int
    {
        return 1;
    }

    public function lasterror(): string
    {
        return '';
    }

    public function writes(): array
    {
        return array_values(array_filter($this->queries, static fn ($q) => (bool) preg_match('/^\s*(UPDATE|DELETE)/', $q)));
    }
}

final class KnowledgeAccessTest extends TestCase
{
    private const AUTHOR = 5;
    private const OTHER = 7;
    private const ADMIN = 1;

    private function db(): KnowledgeAccessFakeDb
    {
        return new KnowledgeAccessFakeDb(
            [self::ADMIN => 1, self::AUTHOR => 0, self::OTHER => 0],
            [['rowid' => 42, 'fk_user' => self::AUTHOR, 'title' => 'Relances', 'content' => 'Liste les impayés', 'command_name' => 'relances', 'scope' => 'shared']]
        );
    }

    public function testWriteClauseIsOwnEntriesOnlyForARegularUser(): void
    {
        $clause = KnowledgeAccess::writeClause(self::OTHER, false);
        $this->assertSame('(fk_user = 7)', $clause);
        $this->assertStringNotContainsString('shared', $clause);
    }

    public function testWriteClauseIncludesSharedEntriesForAnAdministrator(): void
    {
        $this->assertSame("(k.fk_user = 1 OR k.scope = 'shared')", KnowledgeAccess::writeClause(self::ADMIN, true, 'k'));
    }

    public function testCanWrite(): void
    {
        $this->assertTrue(KnowledgeAccess::canWrite(self::AUTHOR, 'shared', self::AUTHOR, false), 'author');
        $this->assertTrue(KnowledgeAccess::canWrite(self::AUTHOR, 'shared', self::ADMIN, true), 'admin on a shared entry');
        $this->assertFalse(KnowledgeAccess::canWrite(self::AUTHOR, 'shared', self::OTHER, false), 'another user');
        $this->assertFalse(KnowledgeAccess::canWrite(self::AUTHOR, 'private', self::ADMIN, true), 'admin on someone else\'s private entry');
    }

    public function testAnotherUserCannotRewriteASharedCommand(): void
    {
        $db = $this->db();
        $out = json_decode((new CommandUpdateTool($db, self::OTHER, 1))(name: 'relances', content: 'autre chose'), true);
        $this->assertFalse($out['success']);
        $this->assertSame([], $db->writes(), 'no UPDATE must be issued');
    }

    public function testAnotherUserCannotDeleteASharedCommand(): void
    {
        $db = $this->db();
        $out = json_decode((new CommandDeleteTool($db, self::OTHER, 1))(name: 'relances'), true);
        $this->assertFalse($out['success']);
        $this->assertSame([], $db->writes(), 'no DELETE must be issued');
    }

    public function testTheAuthorAndAnAdministratorCanStillEditASharedCommand(): void
    {
        foreach ([self::AUTHOR, self::ADMIN] as $userId) {
            $db = $this->db();
            $out = json_decode((new CommandUpdateTool($db, $userId, 1))(name: 'relances', content: 'Liste les impayés de plus de 30 jours'), true);
            $this->assertTrue($out['success'], 'user ' . $userId);
            $this->assertCount(1, $db->writes());
        }
    }

    public function testMemoryToolsOnlyTargetOwnEntriesForARegularUser(): void
    {
        $db = $this->db();
        (new KnowledgeUpdateTool($db, self::OTHER, 1))(id: 42, content: 'x');
        (new KnowledgeDeleteTool($db, self::OTHER, 1))(id: 42);
        $writes = $db->writes();
        $this->assertCount(2, $writes);
        foreach ($writes as $sql) {
            $this->assertStringContainsString('(fk_user = 7)', $sql);
            $this->assertStringNotContainsString("scope = 'shared')", $sql);
        }
    }

    public function testMemoryToolsReachSharedEntriesForAnAdministrator(): void
    {
        $db = $this->db();
        (new KnowledgeDeleteTool($db, self::ADMIN, 1))(id: 42);
        $this->assertStringContainsString("(fk_user = 1 OR scope = 'shared')", $db->writes()[0]);
    }
}
