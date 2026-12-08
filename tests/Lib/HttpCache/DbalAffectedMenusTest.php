<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\HttpCache;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Masilia\IbexaMenus\HttpCache\DbalAffectedMenus;
use PHPUnit\Framework\TestCase;

final class DbalAffectedMenusTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite is not available.');
        }
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE menu_manager_menu (id INTEGER PRIMARY KEY, root_location_id INTEGER NULL)');
        $this->db->executeStatement('CREATE TABLE menu_manager_menu_item (id INTEGER PRIMARY KEY, menu_id INTEGER NOT NULL, content_id INTEGER NULL)');
        $this->db->executeStatement('INSERT INTO menu_manager_menu (id, root_location_id) VALUES (1, 62), (2, 62), (3, 313), (4, NULL)');
        $this->db->executeStatement('INSERT INTO menu_manager_menu_item (id, menu_id, content_id) VALUES (1, 1, 5), (2, 1, 5), (3, 2, 5), (4, 3, 6), (5, 3, NULL)');
    }

    public function testTheMenusThatHaveAnItemForAContentAreFoundOnce(): void
    {
        $affected = new DbalAffectedMenus($this->db);

        self::assertSame([1, 2], $affected->byContent([5]));
        self::assertSame([1, 2, 3], $affected->byContent([5, 6, 7]));
        self::assertSame([], $affected->byContent([99]));
        self::assertSame([], $affected->byContent([]));
    }

    public function testTheMenusOfTheSitesOfThePathAreFound(): void
    {
        $affected = new DbalAffectedMenus($this->db);

        self::assertSame([1, 2], $affected->bySiteRoot([1, 2, 62, 105]));
        self::assertSame([1, 2, 3], $affected->bySiteRoot([62, 313]));
        self::assertSame([], $affected->bySiteRoot([900]));
        self::assertSame([], $affected->bySiteRoot([]));
    }
}
