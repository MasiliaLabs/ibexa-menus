<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Persistence;

use Masilia\Contracts\IbexaMenus\Exception\DuplicateMenu;
use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Persistence\Entity\ContainerMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\ContentMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\LinkMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;

final class DoctrineMenuServiceTest extends TestCase
{
    private InMemoryMenuRepository $repository;

    private DoctrineMenuService $service;

    protected function setUp(): void
    {
        $this->repository = new InMemoryMenuRepository();
        $this->service = new DoctrineMenuService($this->repository, new FixedLanguages(), new RecordingInvalidator($this->repository), Installation::scopes());
    }

    private function text(string $text): LocalizedText
    {
        return LocalizedText::of(['eng-GB' => $text]);
    }

    /** @param list<ItemDraft> $children */
    private function link(string $name, string $url = '/', ?int $id = null, ?string $key = null, array $children = []): ItemDraft
    {
        return new ItemDraft(ItemKind::Link, $this->text($name), $this->text($url), id: $id, key: $key, children: $children);
    }

    /** A menu "Main" with: Home, and Group > [About, Page (content 12)]. Returns [menu id, [name => id]]. */
    private function seeded(): array
    {
        $menu = new Menu('Main', 'main', 62);
        $home = new LinkMenuItem($menu, null, 0);
        $home->describe($this->text('Home'), $this->text('/'), null, true);
        $group = new ContainerMenuItem($menu, null, 1);
        $group->describe($this->text('Group'), LocalizedText::empty(), null, true);
        $about = new LinkMenuItem($menu, $group, 0);
        $about->describe($this->text('About'), $this->text('/about'), null, true);
        $page = new ContentMenuItem($menu, $group, 1);
        $page->pointTo(12);
        $this->repository->seed($menu);
        $this->repository->seed($menu, $home, $group);
        $this->repository->seed($menu, $about, $page);

        return [(int) $menu->id(), ['home' => (int) $home->id(), 'group' => (int) $group->id(), 'about' => (int) $about->id(), 'page' => (int) $page->id()]];
    }

    /** @return list<string> the names of the first level, then of each group, as "Name[child,child]" */
    private function outline(int $menuId): array
    {
        return array_map(
            static fn (Item $item): string => ($item->name->get('eng-GB') ?? '#'.$item->contentId).'['.implode(',', array_map(static fn (Item $child): string => $child->name->get('eng-GB') ?? '#'.$child->contentId, $item->children)).']',
            $this->service->loadTree($menuId)->items,
        );
    }

    public function testSaveTreeRejectsStaleVersion(): void
    {
        [$id] = $this->seeded();
        $tree = $this->service->loadTree($id);

        // Somebody saves first.
        $this->service->saveTree($id, [$this->link('Alone')], $tree->version);

        $this->expectException(VersionConflict::class);
        $this->service->saveTree($id, [$this->link('Mine')], $tree->version);
    }

    public function testSavingLocksTheMenuBeforeAnyRead(): void
    {
        [$id] = $this->seeded();
        $version = $this->service->loadTree($id)->version;
        $this->repository->log = [];

        $this->service->saveTree($id, [$this->link('One')], $version);

        // The row is taken first thing in the transaction: a plain read before it would fix the snapshot, and the version would be checked
        // against what the menu was before another save that the lock waited for.
        self::assertSame(['begin', 'lock:'.$id], \array_slice($this->repository->log, 0, 2));
    }

    public function testDeletingLocksTheMenuToo(): void
    {
        [$id] = $this->seeded();
        $this->repository->log = [];

        $this->service->deleteMenu($id);

        self::assertSame(['begin', 'lock:'.$id], \array_slice($this->repository->log, 0, 2));
    }

    public function testReadingAndCreatingTakeNoLock(): void
    {
        [$id] = $this->seeded();
        $this->repository->log = [];

        $this->service->loadTree($id);
        $this->service->createMenu(new MenuDraft('Footer', 'menu_footer', 62));

        self::assertSame([], array_filter($this->repository->log, static fn (string $entry): bool => str_starts_with($entry, 'lock:')));
    }

    public function testATreeIsReadOnceAndAMenuIsOnlyCountedNeverHydrated(): void
    {
        [$id] = $this->seeded();

        $this->repository->itemsRead = $this->repository->itemCounted = 0;
        $tree = $this->service->loadTree($id);
        self::assertSame([1, 0], [$this->repository->itemsRead, $this->repository->itemCounted], 'loadTree reads the items once and counts that list');
        self::assertSame(\count($this->repository->items($this->repository->menu($id) ?? self::fail())), $tree->menu->itemCount);

        $this->repository->itemsRead = $this->repository->itemCounted = 0;
        $this->service->loadMenu($id);
        $this->service->findMenu('main', 62);
        $this->service->findMenuForScope('main', null);
        self::assertSame(0, $this->repository->itemsRead, 'a menu is not loaded with its items just to count them');
        self::assertSame(2, $this->repository->itemCounted);
    }

    public function testATextForEveryLanguageIsWrittenInTheLanguagesOfTheScopeOfTheMenu(): void
    {
        $everyLanguage = static fn (): ItemDraft => new ItemDraft(ItemKind::Link, LocalizedText::of([LocalizedText::ANY => 'Contact']), LocalizedText::of([LocalizedText::ANY => '/contact']));
        $stored = function (?string $scope) use ($everyLanguage): array {
            $menu = $this->service->createMenu(new MenuDraft('Main '.($scope ?? 'all'), 'main', null, null, $scope));
            $saved = $this->service->saveTree($menu->id, [$everyLanguage()], $this->service->loadTree($menu->id)->version)->tree;

            return $saved->items[0]->name->toArray();
        };

        self::assertSame(['fre-FR' => 'Contact'], $stored('site_fr'), 'a menu of the French siteaccess is written in French only');
        self::assertSame(['eng-GB' => 'Contact', 'fre-FR' => 'Contact'], $stored('site_group'), 'a site: the languages of its siteaccesses that the repository has enabled');
        self::assertSame(['eng-GB' => 'Contact', 'fre-FR' => 'Contact'], $stored(null), 'every site: all the languages that a site shows');
    }

    public function testDeleteUnknownMenuThrows(): void
    {
        $this->expectException(MenuNotFound::class);

        $this->service->deleteMenu(404);
    }

    public function testDuplicateTypeAndRootIsRefused(): void
    {
        $this->service->createMenu(new MenuDraft('Main', 'main', 62));

        $this->expectException(DuplicateMenu::class);
        $this->service->createMenu(new MenuDraft('Another main', 'main', 62));
    }

    public function testTheSameTypeOnAnotherSiteOrAnotherTypeOnTheSameSiteIsNotADuplicate(): void
    {
        $this->service->createMenu(new MenuDraft('Main', 'main', 62));
        $this->service->createMenu(new MenuDraft('Main of another site', 'main', 313));
        $this->service->createMenu(new MenuDraft('Footer', 'menu_footer', 62));
        $this->service->createMenu(new MenuDraft('Free menu 1', null, null));
        $this->service->createMenu(new MenuDraft('Free menu 2', null, null));

        self::assertCount(5, $this->service->listMenus());
        self::assertSame('Footer', $this->service->findMenu('menu_footer', 62)?->name);
        self::assertNull($this->service->findMenu('menu_footer', 313));
    }

    public function testInvalidatesMenuTagAfterCommit(): void
    {
        [$id] = $this->seeded();
        $this->repository->log = [];

        $this->service->saveTree($id, [$this->link('One')], $this->service->loadTree($id)->version);

        $log = $this->repository->log;
        self::assertSame('commit', $log[array_search('menu:'.$id, $log, true) - 1] ?? null, 'The caches are told once the work is committed, not before.');
        self::assertNotContains('menus', $log, 'The type and the site did not change: only this menu is stale.');
    }

    public function testNothingIsInvalidatedWhenTheSaveFails(): void
    {
        [$id] = $this->seeded();
        $version = $this->service->loadTree($id)->version;
        $this->repository->log = [];

        try {
            $this->service->saveTree($id, [$this->link('Bad', 'javascript:alert(1)')], $version);
            self::fail('The tree was accepted.');
        } catch (InvalidMenu $e) {
            self::assertSame('items.0.url.eng-GB', $e->problems[0]->path);
        }

        self::assertNotContains('menu:'.$id, $this->repository->log);
        self::assertSame(['Home[]', 'Group[About,#12]'], $this->outline($id));
    }

    public function testSaveTreeKeepsMovesCreatesAndDeletes(): void
    {
        [$id, $ids] = $this->seeded();
        $tree = $this->service->loadTree($id);

        // About leaves the group and goes first; Home goes under a new group; the group and the content item are deleted.
        $result = $this->service->saveTree($id, [
            $this->link('About', '/about', $ids['about']),
            new ItemDraft(ItemKind::Container, $this->text('New group'), LocalizedText::empty(), key: 'g', children: [
                $this->link('Home', '/', $ids['home']),
                $this->link('Contact', '/contact', key: 'c'),
            ]),
        ], $tree->version);

        self::assertSame(['About[]', 'New group[Home,Contact]'], $this->outline($id));
        self::assertEqualsCanonicalizing(['g', 'c'], array_keys($result->idMap));
        $created = array_map(static fn (Item $item): int => $item->id, $result->tree->items[1]->children);
        self::assertSame($ids['home'], $created[0]);
        self::assertSame($result->idMap['c'], $created[1]);
        self::assertSame($result->idMap['g'], $result->tree->items[1]->id);
        self::assertSame(4, $result->tree->menu->itemCount, 'About, the new group, Home and Contact: the group, its content item and nothing else is gone.');
    }

    public function testAChangeIsKeptNotRecreated(): void
    {
        [$id, $ids] = $this->seeded();

        $result = $this->service->saveTree($id, [
            $this->link('Home renamed', '/start', $ids['home']),
            new ItemDraft(ItemKind::Container, $this->text('Group'), LocalizedText::empty(), id: $ids['group'], children: [
                $this->link('About', '/about', $ids['about']),
                new ItemDraft(ItemKind::Content, LocalizedText::of(['fre-FR' => 'Page']), LocalizedText::empty(), id: $ids['page']),
            ]),
        ], $this->service->loadTree($id)->version);

        self::assertSame([$ids['home'], $ids['group']], array_map(static fn (Item $item): int => $item->id, $result->tree->items));
        self::assertSame('/start', $result->tree->items[0]->url->get('eng-GB'));
        $content = $result->tree->items[1]->children[1];
        self::assertSame(12, $content->contentId, 'The content item keeps its content when the draft does not say it.');
        self::assertSame('Page', $content->name->get('fre-FR'));
        self::assertSame([], $result->idMap);
    }

    public function testAGroupWithChildrenIsDeletedWithoutBreakingTheForeignKeys(): void
    {
        [$id, $ids] = $this->seeded();

        $this->service->saveTree($id, [$this->link('Home', '/', $ids['home'])], $this->service->loadTree($id)->version);

        self::assertSame(['Home[]'], $this->outline($id));
        self::assertSame(1, $this->service->loadTree($id)->menu->itemCount);
    }

    public function testNewItemsAreWrittenAfterTheirParent(): void
    {
        [$id] = $this->seeded();

        $this->service->saveTree($id, [
            $this->link('A', children: [$this->link('B', children: [$this->link('C')])]),
        ], $this->service->loadTree($id)->version);

        self::assertSame(['A[B]'], $this->outline($id));
    }

    public function testTheHeaderChangesWithTheTreeInOneTransaction(): void
    {
        [$id] = $this->seeded();
        $this->repository->log = [];
        $version = $this->service->loadTree($id)->version;
        $transactions = $this->repository->transactions;

        $result = $this->service->saveTree($id, [$this->link('Only')], $version, new MenuDraft('Renamed', 'menu_footer', 313));

        self::assertSame('Renamed', $result->tree->menu->name);
        self::assertSame('menu_footer', $result->tree->menu->type);
        self::assertSame(313, $result->tree->menu->rootLocationId);
        self::assertSame($transactions + 1, $this->repository->transactions, 'The header and the tree are written in one transaction.');
        self::assertContains('menus', $this->repository->log, 'The type and the site changed: the lookups by type and site are stale.');
    }

    public function testAMenuForASiteStoresItsScopeAndTakesTheRootOfTheSite(): void
    {
        // The root of the draft is not looked at: the scope says where the menu is, and the siteaccesses of the scope say the root.
        $menu = $this->service->createMenu(new MenuDraft('Main', 'main', 9999, null, 'site_group'));

        self::assertSame('site_group', $menu->scope);
        self::assertSame(62, $menu->rootLocationId);
        self::assertSame(62, $this->service->loadMenu($menu->id)->rootLocationId);
    }

    public function testAMenuForASiteaccessAndOneForItsSiteAreNotDuplicates(): void
    {
        $this->service->createMenu(new MenuDraft('Main', 'main', null, null, 'site_group'));
        $this->service->createMenu(new MenuDraft('Main in Arabic', 'main', null, null, 'site_ar'));

        self::assertSame('Main', $this->service->findMenuForScope('main', 'site_group')?->name);
        self::assertSame('Main in Arabic', $this->service->findMenuForScope('main', 'site_ar')?->name);
        self::assertNull($this->service->findMenuForScope('main', 'site_fr'));
    }

    public function testTwoMenusOfATypeForEverySiteAreRefused(): void
    {
        $this->service->createMenu(new MenuDraft('Main', 'main'));
        // Another type for every site is not a duplicate.
        $this->service->createMenu(new MenuDraft('Footer', 'footer'));

        $this->expectException(DuplicateMenu::class);
        $this->service->createMenu(new MenuDraft('Another main', 'main'));
    }

    public function testTwoMenusOfATypeForTheSameScopeAreRefused(): void
    {
        $this->service->createMenu(new MenuDraft('Main', 'main', null, null, 'site_group'));

        $this->expectException(DuplicateMenu::class);
        $this->expectExceptionMessage('"main" for "site_group"');
        $this->service->createMenu(new MenuDraft('Another main', 'main', null, null, 'site_group'));
    }

    public function testAScopeThatDoesNotExistIsRefusedWithItsPath(): void
    {
        try {
            $this->service->createMenu(new MenuDraft('Main', 'main', null, null, 'nothing_group'));
            self::fail('The menu was accepted.');
        } catch (InvalidMenu $e) {
            self::assertSame('scope', $e->problems[0]->path);
        }
    }

    public function testAMenuThatOnlyKnowsARootStillWorksAndAScopedOneOfTheSameSiteComesFirst(): void
    {
        $legacy = $this->service->createMenu(new MenuDraft('Legacy', 'main', 62));

        self::assertNull($legacy->scope);
        self::assertSame($legacy->id, $this->service->findMenu('main', 62)?->id);

        $scoped = $this->service->createMenu(new MenuDraft('Scoped', 'main', null, null, 'site_group'));

        self::assertSame($scoped->id, $this->service->findMenu('main', 62)?->id, 'A menu made for the site wins over a menu that only knows the root.');
        self::assertNull($this->service->findMenuForScope('main', null), 'The menu of every site is a menu with neither scope nor root.');
    }

    public function testTheMenuOfEverySiteHasNeitherScopeNorRoot(): void
    {
        $menu = $this->service->createMenu(new MenuDraft('Everywhere', 'main'));

        self::assertNull($menu->scope);
        self::assertNull($menu->rootLocationId);
        self::assertSame($menu->id, $this->service->findMenuForScope('main', null)?->id);
    }

    public function testChangingTheScopeInTheHeaderMovesTheRootAndStalesTheLookups(): void
    {
        [$id] = $this->seeded();
        $this->repository->log = [];
        $version = $this->service->loadTree($id)->version;

        $result = $this->service->saveTree($id, [$this->link('Only')], $version, new MenuDraft('Main', 'main', null, null, 'mattcch_group'));

        self::assertSame('mattcch_group', $result->tree->menu->scope);
        self::assertSame(795, $result->tree->menu->rootLocationId);
        self::assertContains('menus', $this->repository->log, 'The site changed: the lookups by type and site are stale.');
        self::assertNotSame($version, $result->tree->version, 'The scope is part of what a menu is: the version moves with it.');
    }

    public function testAHeaderWithoutScopeAndRootMakesTheMenuOneOfEverySite(): void
    {
        $menu = $this->service->createMenu(new MenuDraft('Main', 'main', null, null, 'site_group'));
        $tree = $this->service->loadTree($menu->id);

        $result = $this->service->saveTree($menu->id, [], $tree->version, new MenuDraft('Main', 'main'));

        self::assertNull($result->tree->menu->scope);
        self::assertNull($result->tree->menu->rootLocationId);
    }

    public function testAHeaderThatClashesWithAnotherMenuIsRefused(): void
    {
        [$id] = $this->seeded();
        $this->service->createMenu(new MenuDraft('Footer', 'menu_footer', 62));

        $this->expectException(DuplicateMenu::class);
        $this->service->saveTree($id, [$this->link('Only')], $this->service->loadTree($id)->version, new MenuDraft('Main', 'menu_footer', 62));
    }

    public function testAMenuMayKeepItsOwnTypeAndSiteWhenItIsRenamed(): void
    {
        [$id] = $this->seeded();

        $result = $this->service->saveTree($id, [$this->link('Only')], $this->service->loadTree($id)->version, new MenuDraft('Main renamed', 'main', 62));

        self::assertSame('Main renamed', $result->tree->menu->name);
    }

    public function testTheHeaderIsChecked(): void
    {
        foreach ([new MenuDraft('  '), new MenuDraft(str_repeat('x', 256)), new MenuDraft('Menu', ''), new MenuDraft('Menu', 'main', 0)] as $draft) {
            try {
                $this->service->createMenu($draft);
                self::fail('The menu was accepted.');
            } catch (InvalidMenu $e) {
                self::assertNotEmpty($e->problems);
            }
        }
    }

    public function testDeletingAMenuDeletesItsItemsAndTheCachesAreTold(): void
    {
        [$id] = $this->seeded();
        $other = $this->service->createMenu(new MenuDraft('Other', 'menu_footer', 62));
        $this->repository->log = [];

        $this->service->deleteMenu($id);

        self::assertCount(1, $this->service->listMenus());
        self::assertSame($other->id, $this->service->listMenus()[0]->id);
        self::assertContains('menus', $this->repository->log);
        $this->expectException(MenuNotFound::class);
        $this->service->loadMenu($id);
    }

    public function testListMenusCountsTheItemsAndLoadsByRemoteId(): void
    {
        [$id] = $this->seeded();

        $menu = $this->service->listMenus()[0];
        self::assertSame(4, $menu->itemCount);
        self::assertSame($id, $this->service->loadMenuByRemoteId($menu->remoteId)->id);
        $this->expectException(MenuNotFound::class);
        $this->service->loadMenuByRemoteId('nope');
    }

    public function testACreatedMenuKeepsTheRemoteIdItWasGiven(): void
    {
        $menu = $this->service->createMenu(new MenuDraft('Imported', 'main', 99, 'from-prod'));

        self::assertSame('from-prod', $menu->remoteId);
        $this->expectException(InvalidMenu::class);
        $this->service->createMenu(new MenuDraft('Again', 'menu_footer', 99, 'from-prod'));
    }
}
