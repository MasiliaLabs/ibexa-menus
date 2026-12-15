<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Exchange;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Masilia\IbexaMenus\Exchange\CheckFinding;
use Masilia\IbexaMenus\Exchange\MenuChecker;
use Masilia\IbexaMenus\Tests\Support\Installation;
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
        $this->db->executeStatement('CREATE TABLE menu_manager_menu (id INTEGER PRIMARY KEY, name VARCHAR(255), type VARCHAR(255) NULL, root_location_id INTEGER NULL, scope VARCHAR(255) NULL)');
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
        return array_map(static fn (CheckFinding $f): string => $f->code.':'.$f->itemId, (new MenuChecker($this->db, Installation::scopes()))->check($fix)['findings']);
    }

    public function testConsistentRowsHaveNoFinding(): void
    {
        $this->item(['id' => 1, 'url' => 'content:184', 'content_id' => 184]);
        $this->item(['id' => 2, 'type' => 'menuitem', 'url' => '{"eng-GB":"/"}']);
        $this->item(['id' => 3, 'type' => 'containermenuitem', 'url' => null, 'name' => null]);

        self::assertSame([], $this->codes());
    }

    public function testALinkOrAGroupWithNoNameInTheLanguageOfASiteaccessIsReportedForInformation(): void
    {
        $this->db->insert('menu_manager_menu', ['id' => 5, 'name' => 'French', 'type' => 'main', 'root_location_id' => 62, 'scope' => 'site_fr']);
        $this->db->insert('menu_manager_menu', ['id' => 6, 'name' => 'Site', 'type' => 'menu_footer', 'root_location_id' => 62, 'scope' => 'site_group']);
        $this->item(['id' => 1, 'menu_id' => 5, 'type' => 'menuitem', 'url' => '{"fre-FR":"/"}', 'name' => '{"eng-GB":"Home"}']);
        $this->item(['id' => 2, 'menu_id' => 5, 'type' => 'menuitem', 'url' => '{"fre-FR":"/"}', 'name' => '{"eng-GB":"Home","fre-FR":"Accueil"}']);
        $this->item(['id' => 3, 'menu_id' => 5, 'type' => 'containermenuitem', 'url' => null, 'name' => '{"eng-GB":"Group"}']);
        $this->item(['id' => 4, 'menu_id' => 5, 'type' => 'contentmenuitem', 'url' => 'content:184', 'content_id' => 184, 'name' => null]);
        $this->item(['id' => 7, 'menu_id' => 6, 'type' => 'menuitem', 'url' => '{"eng-GB":"/"}', 'name' => '{"fre-FR":"Contact"}']);
        $this->item(['id' => 8, 'menu_id' => 6, 'type' => 'menuitem', 'url' => '{"eng-GB":"/"}', 'name' => 'Plain']);

        $findings = (new MenuChecker($this->db, Installation::scopes()))->check()['findings'];
        $byItem = array_column(array_map(static fn (CheckFinding $f): array => [$f->itemId, $f], array_filter($findings, static fn (CheckFinding $f): bool => $f->code === CheckFinding::UNTRANSLATED)), 1, 0);

        self::assertSame([1, 3, 7], array_keys($byItem), 'a link and a group with no French name; a French name of the site: its English and Arabic siteaccesses have none');
        self::assertStringContainsString('site_fr', $byItem[1]->message);
        self::assertStringContainsString('site, site_ar', $byItem[7]->message);
        self::assertFalse($byItem[1]->blocking, 'it is said for information: the menu is not wrong, only partly shown');
        self::assertFalse($byItem[1]->fixable);
    }

    public function testAnEmptyOrWrongContentIdIsFoundAndFixedFromTheAddress(): void
    {
        $this->item(['id' => 1, 'url' => 'content:184', 'content_id' => null]);
        $this->item(['id' => 2, 'url' => 'content:12', 'content_id' => 184]);

        self::assertSame(['content_id_missing:1', 'content_id_mismatch:2'], $this->codes());

        $checker = new MenuChecker($this->db, Installation::scopes());
        self::assertSame(2, $checker->check(true)['fixed']);
        self::assertSame([], $this->codes());
        self::assertSame([184, 12], array_map(intval(...), $this->db->fetchFirstColumn('SELECT content_id FROM menu_manager_menu_item ORDER BY id')));
        self::assertSame(0, $checker->check(true)['fixed'], 'a second run repairs nothing');
    }

    public function testAContentThatIsGoneIsReportedAndNotFixable(): void
    {
        $this->item(['id' => 1, 'url' => 'content:999', 'content_id' => 999]);

        $findings = (new MenuChecker($this->db, Installation::scopes()))->check(true)['findings'];

        self::assertSame(['content_gone'], array_map(static fn (CheckFinding $f): string => $f->code, $findings));
        self::assertFalse($findings[0]->fixable);
        self::assertTrue($findings[0]->blocking);
    }

    public function testAContentItemThatNamesNoContentIsReported(): void
    {
        $this->item(['id' => 1, 'url' => 'nonsense', 'content_id' => null]);

        self::assertSame(['no_content:1'], $this->codes());
    }

    public function testALinkWithAnAddressOnAnotherHostWrittenAsAPathIsFoundAndBlocks(): void
    {
        $this->item(['id' => 1, 'type' => 'menuitem', 'url' => '{"eng-GB":"/ok","fre-FR":"//evil.test/x"}']);
        $this->item(['id' => 2, 'type' => 'menuitem', 'url' => '//plain.test']);
        $this->item(['id' => 3, 'type' => 'menuitem', 'url' => '{"eng-GB":"https://example.org","fre-FR":"/\\evil.test"}']);
        $this->item(['id' => 4, 'type' => 'menuitem', 'url' => '{"eng-GB":"javascript:alert(1)"}']);

        $findings = (new MenuChecker($this->db, Installation::scopes()))->check()['findings'];

        self::assertSame(['url_refused:1', 'url_refused:2', 'url_refused:3', 'url_refused:4'], array_map(static fn (CheckFinding $f): string => $f->code.':'.$f->itemId, $findings));
        self::assertSame([true, true, true, true], array_map(static fn (CheckFinding $f): bool => $f->blocking, $findings));
        self::assertSame([false], array_unique(array_map(static fn (CheckFinding $f): bool => $f->fixable, $findings)), 'only a person knows where the link should go');
    }

    public function testAnOldPlainTextNameIsOnlyForInformation(): void
    {
        $this->item(['id' => 1, 'url' => 'content:184', 'content_id' => 184, 'name' => 'Plain']);

        $findings = (new MenuChecker($this->db, Installation::scopes()))->check()['findings'];

        self::assertSame(['legacy_name'], array_map(static fn (CheckFinding $f): string => $f->code, $findings));
        self::assertFalse($findings[0]->blocking);
    }

    /** @param array<string, mixed> $row */
    private function menu(array $row): void
    {
        $this->db->insert('menu_manager_menu', $row + ['name' => 'Menu '.$row['id'], 'type' => 'main', 'root_location_id' => null, 'scope' => null]);
    }

    /** @return list<array{string, bool, bool}> code, fixable, blocking of the findings about menus */
    private function menuFindings(): array
    {
        return array_map(static fn (CheckFinding $f): array => [$f->code.':'.$f->menuId, $f->fixable, $f->blocking], (new MenuChecker($this->db, Installation::scopes()))->check()['findings']);
    }

    public function testAMenuOfBeforeTheScopesIsGivenTheOneSiteThatHasItsRoot(): void
    {
        $this->menu(['id' => 1, 'root_location_id' => 62]);
        $this->menu(['id' => 2, 'type' => 'footer', 'root_location_id' => 795]);
        $this->menu(['id' => 3, 'type' => 'main']);

        self::assertSame([['legacy_scope:1', true, false], ['legacy_scope:2', true, false]], $this->menuFindings(), 'a menu for every site is as it should be');

        $checker = new MenuChecker($this->db, Installation::scopes());
        self::assertSame(2, $checker->check(true)['fixed']);
        self::assertSame([['site_group', 62], ['mattcch_group', 795], [null, null]], array_map(array_values(...), $this->db->fetchAllAssociative('SELECT scope, root_location_id FROM menu_manager_menu ORDER BY id')), 'the root stays');
        self::assertSame([], $this->menuFindings());
        self::assertSame(0, $checker->check(true)['fixed'], 'a second run repairs nothing');
    }

    public function testAMenuWhoseRootIsNoSiteOrWhoseSiteHasAMenuOfThatTypeIsReportedAndLeftAlone(): void
    {
        $this->menu(['id' => 1, 'root_location_id' => 999]);
        $this->menu(['id' => 2, 'root_location_id' => 2]);
        $this->menu(['id' => 3, 'scope' => 'site_group', 'root_location_id' => 62]);
        $this->menu(['id' => 4, 'root_location_id' => 62]);

        $findings = $this->menuFindings();

        self::assertSame([['legacy_scope:1', false, false], ['legacy_scope:2', false, false], ['legacy_scope:4', false, false]], $findings);
        self::assertSame(0, (new MenuChecker($this->db, Installation::scopes()))->check(true)['fixed']);
        self::assertNull($this->db->fetchOne('SELECT scope FROM menu_manager_menu WHERE id = 4'));
    }

    public function testTwoMenusOfATypeForTheSameRootAreNotBothGivenTheSite(): void
    {
        $this->menu(['id' => 1, 'root_location_id' => 62]);
        $this->menu(['id' => 2, 'root_location_id' => 62]);

        $checker = new MenuChecker($this->db, Installation::scopes());

        self::assertSame(1, $checker->check(true)['fixed'], 'the first one only: the key of a scope is unique');
        self::assertSame(['site_group', null], $this->db->fetchFirstColumn('SELECT scope FROM menu_manager_menu ORDER BY id'));
    }

    public function testAScopeThatNoLongerExistsBlocksAndARootThatMovedIsFixed(): void
    {
        $this->menu(['id' => 1, 'scope' => 'gone_group', 'root_location_id' => 62]);
        $this->menu(['id' => 2, 'type' => 'footer', 'scope' => 'site_ar', 'root_location_id' => 313]);
        $this->menu(['id' => 3, 'type' => 'other', 'scope' => 'site_ar', 'root_location_id' => 62]);

        self::assertSame([['unknown_scope:1', false, true], ['root_of_scope:2', true, true]], $this->menuFindings());

        $checker = new MenuChecker($this->db, Installation::scopes());
        self::assertSame(1, $checker->check(true)['fixed']);
        self::assertSame(62, (int) $this->db->fetchOne('SELECT root_location_id FROM menu_manager_menu WHERE id = 2'));
    }
}
