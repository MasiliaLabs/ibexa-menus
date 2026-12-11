<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Database;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\Exception\AbortMigration;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000000;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261206000100;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000000;
use Masilia\Bundle\IbexaMenus\Migrations\Version20261210000100;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/** The name of an item is a TEXT, on tables made by the first migrations of the package and filled as on a site. */
#[Group('mariadb')]
final class MenuItemNameMigrationTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $url = Database::url() ?? self::markTestSkipped('MENUS_TEST_DATABASE_URL is not set: these tests need a throw-away MariaDB.');
        $this->db = Database::connection($url);
        Database::empty($this->db);
        Database::migrate($this->db, Version20261206000000::class);
        $this->db->executeStatement("INSERT INTO menu_manager_menu (name, root_location_id, type, remote_id) VALUES ('Imal main', 62, 'main', 'r1')");
        $this->db->executeStatement("INSERT INTO menu_manager_menu_item (menu_id, name, url, position, options, remote_id, type) VALUES (1, '{\"eng-GB\":\"Home\",\"fre-FR\":\"Accueil\"}', '{\"eng-GB\":\"/\"}', 0, '[]', 'i1', 'menuitem')");
        Database::migrate($this->db, Version20261206000100::class);
        Database::migrate($this->db, Version20261210000000::class);
    }

    private function typeOfName(): string
    {
        return strtolower((string) $this->db->fetchOne("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'menu_manager_menu_item' AND COLUMN_NAME = 'name'"));
    }

    public function testTheNameBecomesATextThatHoldsSeveralLongLanguagesAndKeepsWhatWasThere(): void
    {
        self::assertSame('varchar', $this->typeOfName(), 'the table of before');

        Database::migrate($this->db, Version20261210000100::class);

        self::assertSame('text', $this->typeOfName());
        self::assertSame('{"eng-GB":"Home","fre-FR":"Accueil"}', $this->db->fetchOne('SELECT name FROM menu_manager_menu_item WHERE id = 1'));

        $long = json_encode(['eng-GB' => str_repeat('é', 255), 'fre-FR' => str_repeat('é', 255), 'ara-SA' => str_repeat('ع', 255)], \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR);
        $this->db->executeStatement("INSERT INTO menu_manager_menu_item (menu_id, name, position, options, remote_id, type) VALUES (1, ?, 1, '[]', 'i2', 'menuitem')", [$long]);
        self::assertSame($long, $this->db->fetchOne('SELECT name FROM menu_manager_menu_item WHERE remote_id = ?', ['i2']), 'three languages of 255 characters each fit now');
    }

    public function testRunningItTwiceChangesNothing(): void
    {
        Database::migrate($this->db, Version20261210000100::class);
        $before = $this->db->fetchAllAssociative('SHOW CREATE TABLE menu_manager_menu_item');

        Database::migrate($this->db, Version20261210000100::class);

        self::assertSame($before, $this->db->fetchAllAssociative('SHOW CREATE TABLE menu_manager_menu_item'));
    }

    public function testGoingDownIsRefusedWhileAnItemHasALongerName(): void
    {
        Database::migrate($this->db, Version20261210000100::class);
        $this->db->executeStatement("INSERT INTO menu_manager_menu_item (menu_id, name, position, options, remote_id, type) VALUES (1, ?, 1, '[]', 'i2', 'menuitem')", [str_repeat('x', 300)]);

        try {
            Database::migrate($this->db, Version20261210000100::class, 'down');
            self::fail('The migration went down and would have cut a name.');
        } catch (AbortMigration $e) {
            self::assertStringContainsString('items 2', $e->getMessage());
        }
        self::assertSame('text', $this->typeOfName(), 'nothing was changed');
    }

    public function testGoingDownPutsTheColumnBackWhenNoNameIsLong(): void
    {
        Database::migrate($this->db, Version20261210000100::class);

        Database::migrate($this->db, Version20261210000100::class, 'down');

        self::assertSame('varchar', $this->typeOfName());
    }
}
