<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Database;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\Tools\SchemaTool;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000000;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000100;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000200;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000000;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000100;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000200;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * All the migrations of the package, in order, on the database of a site that ran the Novactive menu manager (the fixture
 * `tests/fixtures/database/novactive.sql`) and on a database that has none of the menus: what a site does when it installs the package.
 */
#[Group('mariadb')]
final class NovactiveUpgradeTest extends TestCase
{
    private const array MIGRATIONS = [Version20261206000000::class, Version20261206000100::class, Version20261206000200::class, Version20261210000000::class, Version20261210000100::class, Version20261210000200::class];
    private const array TABLES = ['menu_manager_menu', 'menu_manager_menu_item', 'menu_manager_menu_revision'];

    private Connection $db;

    protected function setUp(): void
    {
        $url = Database::url() ?? self::markTestSkipped('MENUS_TEST_DATABASE_URL is not set: these tests need a throw-away MariaDB.');
        $this->db = Database::connection($url);
        Database::empty($this->db);
        foreach (['ibexa_policy_limitation_value', 'ibexa_policy_limitation', 'ibexa_policy'] as $table) {
            $this->db->executeStatement('DROP TABLE IF EXISTS '.$table);
        }
    }

    private function loadFixture(bool $menus = true): void
    {
        $sql = (string) file_get_contents(__DIR__.'/../fixtures/database/novactive.sql');
        foreach (preg_split('/;\s*\n/', $sql) ?: [] as $statement) {
            $statement = trim(preg_replace('/^--.*$/m', '', $statement) ?? '');
            // On a database without the menus the tables of Ibexa are there, and nothing of the menus.
            if ($statement !== '' && ($menus || !str_contains($statement, 'menu_manager_menu'))) {
                $this->db->executeStatement($statement);
            }
        }
    }

    private function migrateAll(): void
    {
        foreach (self::MIGRATIONS as $migration) {
            Database::migrate($this->db, $migration);
        }
    }

    /** @return array<string, mixed> everything the migrations could have changed: the tables as they are made and what is in them */
    private function state(): array
    {
        $state = [];
        foreach ([...self::TABLES, 'ibexa_policy', 'ibexa_policy_limitation', 'ibexa_policy_limitation_value'] as $table) {
            $state[$table] = ['create' => $this->db->fetchAllAssociative('SHOW CREATE TABLE '.$table), 'rows' => $this->db->fetchAllAssociative('SELECT * FROM '.$table.' ORDER BY id')];
        }

        return $state;
    }

    public function testTheMenusOfNovactiveKeepWhatTheyHaveAndGetWhatThePackageNeeds(): void
    {
        $this->loadFixture();

        $this->migrateAll();

        self::assertSame([3, 7], [(int) $this->db->fetchOne('SELECT COUNT(*) FROM menu_manager_menu'), (int) $this->db->fetchOne('SELECT COUNT(*) FROM menu_manager_menu_item')]);
        self::assertSame(['Main menu/62/main', 'Footer/62/menu_footer', 'Main menu/313/main'], array_map(static fn (array $row): string => $row['name'].'/'.$row['root_location_id'].'/'.$row['type'], $this->db->fetchAllAssociative('SELECT name, root_location_id, type FROM menu_manager_menu ORDER BY id')), 'the menus are as they were');
        self::assertSame([null, null, null], array_column($this->db->fetchAllAssociative('SELECT scope FROM menu_manager_menu'), 'scope'), 'a menu of before the scopes has none: it works by its root until `check --fix` gives it its site');

        $remoteIds = array_merge($this->db->fetchFirstColumn('SELECT remote_id FROM menu_manager_menu'), $this->db->fetchFirstColumn('SELECT remote_id FROM menu_manager_menu_item'));
        self::assertNotContains(null, $remoteIds);
        self::assertNotContains('', $remoteIds);
        self::assertCount(\count(array_unique($remoteIds)), $remoteIds, 'every menu and item has its own remote id');
        self::assertContains('footer-remote', $remoteIds, 'a remote id that was there stays');
        self::assertContains('resources-remote', $remoteIds);

        self::assertSame([[2, 12], [3, 184]], array_map(static fn (array $row): array => [(int) $row['id'], (int) $row['content_id']], $this->db->fetchAllAssociative('SELECT id, content_id FROM menu_manager_menu_item WHERE content_id IS NOT NULL ORDER BY id')), 'the page of a content item is in a column that can be searched');
        self::assertSame('text', $this->db->fetchOne("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu_manager_menu_item' AND COLUMN_NAME = 'name'"));
        self::assertSame('Docs', $this->db->fetchOne('SELECT name FROM menu_manager_menu_item WHERE id = 5'));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?', ['menu_manager_menu_revision']));
    }

    public function testThePoliciesOfTheOldModuleAreTheNewOnesWithTheirLimitations(): void
    {
        $this->loadFixture();

        $this->migrateAll();

        self::assertSame(0, (int) $this->db->fetchOne("SELECT COUNT(*) FROM ibexa_policy WHERE module_name = 'menu_manager'"));
        self::assertSame(['1:manage', '1:view', '2:view'], array_map(static fn (array $row): string => $row['role_id'].':'.$row['function_name'], $this->db->fetchAllAssociative("SELECT role_id, function_name FROM ibexa_policy WHERE module_name = 'masilia_menu' ORDER BY role_id, function_name")), 'five functions become two (the ones that say the same are one)');
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM ibexa_policy_limitation l JOIN ibexa_policy p ON p.id = l.policy_id WHERE p.module_name = 'masilia_menu'"), 'the limitation of the policy that stays is kept, the one of the policy that went is gone with it');
        self::assertSame(1, (int) $this->db->fetchOne("SELECT COUNT(*) FROM ibexa_policy WHERE module_name = 'content' AND function_name = 'read'"), 'the policies of the rest of Ibexa are not touched');
        self::assertSame(1, (int) $this->db->fetchOne('SELECT COUNT(*) FROM ibexa_policy_limitation_value'));
    }

    public function testTheTablesAreWhatTheEntitiesExpectOnADatabaseOfNovactive(): void
    {
        $this->loadFixture();

        $this->migrateAll();

        $this->assertSchemaIsTheEntities();
    }

    public function testTheTablesAreCreatedOnADatabaseThatHasNoMenusAndAreWhatTheEntitiesExpect(): void
    {
        $this->loadFixture(false);

        $this->migrateAll();

        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM menu_manager_menu'));
        $this->assertSchemaIsTheEntities();
    }

    public function testRunningAllOfThemAgainChangesNothingNotEvenTheRemoteIdsTheyGave(): void
    {
        $this->loadFixture();
        $this->migrateAll();
        $once = $this->state();

        $this->migrateAll();

        self::assertSame($once, $this->state());
    }

    private function assertSchemaIsTheEntities(): void
    {
        $entities = Database::entities($this->db);
        $sql = (new SchemaTool($entities))->getUpdateSchemaSql($entities->getMetadataFactory()->getAllMetadata());

        self::assertSame([], array_values(array_filter($sql, static fn (string $statement): bool => preg_match('/menu_manager_menu/', $statement) === 1)), 'Doctrine would change nothing in the tables of the menus.');
    }
}
