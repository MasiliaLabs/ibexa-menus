<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Api;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Masilia\IbexaMenus\Api\DbalMenuContents;
use PHPUnit\Framework\TestCase;

final class DbalMenuContentsTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite is not available.');
        }
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE menu_manager_menu_item (id INTEGER PRIMARY KEY, menu_id INTEGER NOT NULL, content_id INTEGER NULL)');
        $this->db->executeStatement('INSERT INTO menu_manager_menu_item (id, menu_id, content_id) VALUES (1, 1, 5), (2, 1, 5), (3, 1, 6), (4, 2, 7), (5, 1, NULL)');
    }

    public function testOnlyThePagesThatTheMenuHasAreGivenAndOnce(): void
    {
        $menus = new DbalMenuContents($this->db);

        self::assertSame([5, 6], $menus->inMenu(1, [5, 6, 7, 8]));
        self::assertSame([7], $menus->inMenu(2, [5, 6, 7, 8]));
        self::assertSame([], $menus->inMenu(3, [5]));
        self::assertSame([], $menus->inMenu(1, []));
    }
}
