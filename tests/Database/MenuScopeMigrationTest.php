<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Database;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\Migrations\Exception\AbortMigration;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000000;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000100;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000000;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * The column `scope`, on the tables of the menu manager of Novactive as they are filled on a site (the first two migrations of the package
 * made them what the package expects), against a real MariaDB.
 */
#[Group('mariadb')]
final class MenuScopeMigrationTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $url = Database::url() ?? self::markTestSkipped('MENUS_TEST_DATABASE_URL is not set: these tests need a throw-away MariaDB.');
        $this->db = Database::connection($url);
        Database::empty($this->db);
        Database::migrate($this->db, Version20261206000000::class);
        $this->db->executeStatement("INSERT INTO menu_manager_menu (name, root_location_id, type, remote_id) VALUES ('Imal main', 62, 'main', 'r1'), ('Africa main', 313, 'main', 'r2'), ('Free', NULL, 'main', 'r3')");
        Database::migrate($this->db, Version20261206000100::class);
    }

    public function testTheColumnIsAddedAndTheKeyPerRootIsReplacedByTheKeyPerScope(): void
    {
        self::assertTrue(Database::hasIndex($this->db, 'menu_manager_menu', 'menu_manager_menu_type_root_uq'), 'The tables of before: one menu of a type per root.');

        Database::migrate($this->db, Version20261210000000::class);

        self::assertTrue(Database::hasColumn($this->db, 'menu_manager_menu', 'scope'));
        self::assertTrue(Database::hasIndex($this->db, 'menu_manager_menu', 'menu_manager_menu_type_scope_uq'));
        self::assertFalse(Database::hasIndex($this->db, 'menu_manager_menu', 'menu_manager_menu_type_root_uq'));
        self::assertSame([['Imal main', 62, null], ['Africa main', 313, null], ['Free', null, null]], array_map(
            array_values(...),
            $this->db->fetchAllAssociative('SELECT name, root_location_id, scope FROM menu_manager_menu ORDER BY id'),
        ), 'The menus that were there keep their root and have no scope.');
    }

    public function testASiteAndOneOfItsSiteaccessesCanHaveAMenuOfTheSameTypeButNotTwoForOneScope(): void
    {
        Database::migrate($this->db, Version20261210000000::class);

        // The menu of a site and the menu of one of its siteaccesses have the same root.
        $this->db->executeStatement("INSERT INTO menu_manager_menu (name, root_location_id, type, remote_id, scope) VALUES ('Site', 795, 'main', 'r4', 'mattcch_group'), ('Siteaccess', 795, 'main', 'r5', 'mattcch_fr')");
        self::assertSame(5, (int) $this->db->fetchOne('SELECT COUNT(*) FROM menu_manager_menu'));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->db->executeStatement("INSERT INTO menu_manager_menu (name, root_location_id, type, remote_id, scope) VALUES ('Again', 795, 'main', 'r6', 'mattcch_group')");
    }

    public function testRunningItTwiceChangesNothing(): void
    {
        Database::migrate($this->db, Version20261210000000::class);
        $before = $this->db->fetchAllAssociative('SHOW CREATE TABLE menu_manager_menu');

        Database::migrate($this->db, Version20261210000000::class);

        self::assertSame($before, $this->db->fetchAllAssociative('SHOW CREATE TABLE menu_manager_menu'));
    }

    public function testGoingDownPutsTheOldKeyBack(): void
    {
        Database::migrate($this->db, Version20261210000000::class);

        Database::migrate($this->db, Version20261210000000::class, 'down');

        self::assertFalse(Database::hasColumn($this->db, 'menu_manager_menu', 'scope'));
        self::assertTrue(Database::hasIndex($this->db, 'menu_manager_menu', 'menu_manager_menu_type_root_uq'));
        self::assertFalse(Database::hasIndex($this->db, 'menu_manager_menu', 'menu_manager_menu_type_scope_uq'));
    }

    public function testGoingDownIsRefusedWhileTwoMenusOfATypeShareARoot(): void
    {
        Database::migrate($this->db, Version20261210000000::class);
        $this->db->executeStatement("INSERT INTO menu_manager_menu (name, root_location_id, type, remote_id, scope) VALUES ('Site', 795, 'main', 'r4', 'mattcch_group'), ('Siteaccess', 795, 'main', 'r5', 'mattcch_fr')");

        try {
            Database::migrate($this->db, Version20261210000000::class, 'down');
            self::fail('The migration went down and would have lost a menu.');
        } catch (AbortMigration $e) {
            self::assertStringContainsString('menus 4,5', $e->getMessage());
        }

        self::assertTrue(Database::hasColumn($this->db, 'menu_manager_menu', 'scope'), 'Nothing was changed.');
    }
}
