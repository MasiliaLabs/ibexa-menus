<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Exchange;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Masilia\IbexaMenus\Exchange\CheckFinding;
use Masilia\IbexaMenus\Exchange\MenuChecker;
use PHPUnit\Framework\TestCase;

final class MenuCheckerTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        if (!\extension_loaded('pdo_sqlite')) {
            self::markTestSkipped('pdo_sqlite is not available.');
        }
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement('CREATE TABLE menu_manager_menu_item (id INTEGER PRIMARY KEY, menu_id INTEGER, type VARCHAR(32), url TEXT, content_id INTEGER NULL, name TEXT NULL)');
        $this->db->executeStatement('CREATE TABLE ibexa_content (id INTEGER PRIMARY KEY)');
        foreach ([184, 12] as $id) {
            $this->db->insert('ibexa_content', ['id' => $id]);
        }
    }

    /** @param array<string, mixed> $row */
    private function item(array $row): void
    {
        $this->db->insert('menu_manager_menu_item', $row + ['menu_id' => 1, 'type' => 'contentmenuitem', 'name' => '{"eng-GB":"x"}']);
    }

    /** @return list<string> */
    private function codes(bool $fix = false): array
    {
        return array_map(static fn (CheckFinding $f): string => $f->code.':'.$f->itemId, (new MenuChecker($this->db))->check($fix)['findings']);
    }

    public function testConsistentRowsHaveNoFinding(): void
    {
        $this->item(['id' => 1, 'url' => 'content:184', 'content_id' => 184]);
        $this->item(['id' => 2, 'type' => 'menuitem', 'url' => '{"eng-GB":"/"}']);
        $this->item(['id' => 3, 'type' => 'containermenuitem', 'url' => null, 'name' => null]);

        self::assertSame([], $this->codes());
    }

    public function testAnEmptyOrWrongContentIdIsFoundAndFixedFromTheAddress(): void
    {
        $this->item(['id' => 1, 'url' => 'content:184', 'content_id' => null]);
        $this->item(['id' => 2, 'url' => 'content:12', 'content_id' => 184]);

        self::assertSame(['content_id_missing:1', 'content_id_mismatch:2'], $this->codes());

        $checker = new MenuChecker($this->db);
        self::assertSame(2, $checker->check(true)['fixed']);
        self::assertSame([], $this->codes());
        self::assertSame([184, 12], array_map(intval(...), $this->db->fetchFirstColumn('SELECT content_id FROM menu_manager_menu_item ORDER BY id')));
        self::assertSame(0, $checker->check(true)['fixed'], 'a second run repairs nothing');
    }

    public function testAContentThatIsGoneIsReportedAndNotFixable(): void
    {
        $this->item(['id' => 1, 'url' => 'content:999', 'content_id' => 999]);

        $findings = (new MenuChecker($this->db))->check(true)['findings'];

        self::assertSame(['content_gone'], array_map(static fn (CheckFinding $f): string => $f->code, $findings));
        self::assertFalse($findings[0]->fixable);
        self::assertTrue($findings[0]->blocking);
    }

    public function testAContentItemThatNamesNoContentIsReported(): void
    {
        $this->item(['id' => 1, 'url' => 'nonsense', 'content_id' => null]);

        self::assertSame(['no_content:1'], $this->codes());
    }

    public function testAnOldPlainTextNameIsOnlyForInformation(): void
    {
        $this->item(['id' => 1, 'url' => 'content:184', 'content_id' => 184, 'name' => 'Plain']);

        $findings = (new MenuChecker($this->db))->check()['findings'];

        self::assertSame(['legacy_name'], array_map(static fn (CheckFinding $f): string => $f->code, $findings));
        self::assertFalse($findings[0]->blocking);
    }
}
