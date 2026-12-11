<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Database;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\SchemaTool;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000000;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000100;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000000;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000100;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000200;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** The table of the revisions, on tables made by the first migrations of the package and filled as on a site. */
#[Group('mariadb')]
final class MenuRevisionMigrationTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $url = Database::url() ?? self::markTestSkipped('MENUS_TEST_DATABASE_URL is not set: these tests need a throw-away MariaDB.');
        $this->db = Database::connection($url);
        Database::empty($this->db);
        Database::migrate($this->db, Version20261206000000::class);
        $this->db->executeStatement("INSERT INTO menu_manager_menu (name, root_location_id, type, remote_id) VALUES ('Imal main', 62, 'main', 'r1'), ('Africa main', 313, 'main', 'r2')");
        Database::migrate($this->db, Version20261206000100::class);
        Database::migrate($this->db, Version20261210000000::class);
        Database::migrate($this->db, Version20261210000100::class);
    }

    private function revision(int $menu, string $tree = '[]'): void
    {
        $this->db->executeStatement("INSERT INTO menu_manager_menu_revision (menu_id, created_at, user_id, version, summary, header, tree) VALUES (?, '2026-12-09 10:00:00', NULL, ?, '{}', '{}', ?)", [$menu, str_repeat('a', 40), $tree]);
    }

    public function testTheTableIsCreatedAndTheMenusAreUntouched(): void
    {
        self::assertFalse(Database::hasColumn($this->db, 'menu_manager_menu_revision', 'id'));

        Database::migrate($this->db, Version20261210000200::class);

        foreach (['id', 'menu_id', 'created_at', 'user_id', 'version', 'summary', 'header', 'tree'] as $column) {
            self::assertTrue(Database::hasColumn($this->db, 'menu_manager_menu_revision', $column), $column);
        }
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM menu_manager_menu'));
    }

    public function testTheTableIsWhatTheEntityExpects(): void
    {
        Database::migrate($this->db, Version20261210000200::class);

        $entities = Database::entities($this->db);
        $tool = new SchemaTool($entities);
        // All the entities: a key to a table that is not in the schema looks like one to drop.
        $sql = $tool->getUpdateSchemaSql($entities->getMetadataFactory()->getAllMetadata());

        self::assertSame([], array_values(array_filter($sql, static fn (string $statement): bool => str_contains($statement, 'menu_manager_menu_revision'))), 'Doctrine would change nothing in the table of the revisions.');
    }

    public function testRunningItTwiceChangesNothingAndKeepsTheRows(): void
    {
        Database::migrate($this->db, Version20261210000200::class);
        $this->revision(1);
        $before = $this->db->fetchAllAssociative('SHOW CREATE TABLE menu_manager_menu_revision');

        Database::migrate($this->db, Version20261210000200::class);

        self::assertSame($before, $this->db->fetchAllAssociative('SHOW CREATE TABLE menu_manager_menu_revision'));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM menu_manager_menu_revision'));
    }

    public function testTheHistoryOfAMenuGoesWithTheMenu(): void
    {
        Database::migrate($this->db, Version20261210000200::class);
        $this->revision(1);
        $this->revision(1);
        $this->revision(2);

        $this->db->executeStatement('DELETE FROM menu_manager_menu WHERE id = 1');

        self::assertSame([2], array_map(intval(...), $this->db->fetchFirstColumn('SELECT menu_id FROM menu_manager_menu_revision')));
    }

    public function testAMenuTreeOfSeveralHundredKilobytesFits(): void
    {
        Database::migrate($this->db, Version20261210000200::class);
        $tree = json_encode([['name' => str_repeat('é', 300000)]], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        $this->revision(1, $tree);

        self::assertSame($tree, $this->db->fetchOne('SELECT tree FROM menu_manager_menu_revision'));
    }

    public function testGoingDownDropsTheTable(): void
    {
        Database::migrate($this->db, Version20261210000200::class);

        Database::migrate($this->db, Version20261210000200::class, 'down');

        self::assertFalse(Database::hasColumn($this->db, 'menu_manager_menu_revision', 'id'));
        self::assertSame(2, (int) $this->db->fetchOne('SELECT COUNT(*) FROM menu_manager_menu'));
    }
}
