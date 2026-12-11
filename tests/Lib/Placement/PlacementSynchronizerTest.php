<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Placement;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\Placement;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Placement\PlacementPlanner;
use Masilia\IbexaMenus\Placement\PlacementSynchronizer;
use Masilia\IbexaMenus\Security\MenuAccess;
use Masilia\IbexaMenus\Tests\Support\FixedAffectedMenus;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

final class PlacementSynchronizerTest extends TestCase
{
    private const int CONTENT = 12;

    private DoctrineMenuService $service;

    /** @var list<array{string, string}> */
    private array $logs = [];

    protected function setUp(): void
    {
        $repository = new InMemoryMenuRepository();
        $this->service = new DoctrineMenuService($repository, new FixedLanguages(), new RecordingInvalidator($repository), Installation::scopes());
        $this->logs = [];
    }

    private function logger(): AbstractLogger
    {
        return new class($this) extends AbstractLogger {
            public function __construct(private readonly PlacementSynchronizerTest $test)
            {
            }

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $this->test->logged((string) $level, (string) $message);
            }
        };
    }

    /** @internal for the logger of the test */
    public function logged(string $level, string $message): void
    {
        $this->logs[] = [$level, $message];
    }

    private function synchronizer(?MenuService $menus = null, array $affected = [], ?MenuAccess $access = null): PlacementSynchronizer
    {
        return new PlacementSynchronizer($menus ?? $this->service, new PlacementPlanner(), new FixedAffectedMenus($affected), $this->logger(), $access ?? Permissions::all($this->createStub(PermissionResolver::class)));
    }

    /** @param array<string, bool|list<string>> $policies */
    private function user(array $policies): MenuAccess
    {
        return Permissions::access($this->createStub(PermissionResolver::class), $policies);
    }

    /**
     * A menu: Home, and a group with one link.
     *
     * @return array{int, int} the id of the menu and of the group
     */
    private function menu(string $type = 'main', int $root = 62, ?string $scope = null): array
    {
        $menu = $this->service->createMenu(new MenuDraft('Menu '.$type, $type, $root, null, $scope));
        $result = $this->service->saveTree($menu->id, [
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Home']), LocalizedText::of(['eng-GB' => '/']), null, true, null, null, 'home'),
            new ItemDraft(ItemKind::Container, LocalizedText::of(['eng-GB' => 'Group']), LocalizedText::empty(), null, true, null, null, 'group', null, [
                new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Docs']), LocalizedText::of(['eng-GB' => '/docs']), null, true, null, null, 'docs'),
            ]),
        ], $this->service->loadTree($menu->id)->version);

        return [$menu->id, $result->idMap['group']];
    }

    /** The tree of a menu as text: the kind and the content of each item, and what is under it. */
    private function outline(int $menuId): string
    {
        return $this->describe($this->service->loadTree($menuId)->items);
    }

    /** @param list<Item> $items */
    private function describe(array $items): string
    {
        return implode(' ', array_map(fn (Item $item): string => ($item->contentId !== null ? 'page'.$item->contentId : ($item->name->get('eng-GB') ?? '?')).($item->children === [] ? '' : '('.$this->describe($item->children).')'), $items));
    }

    private function itemOfContent(int $menuId): Item
    {
        $find = static function (array $items) use (&$find): ?Item {
            foreach ($items as $item) {
                if ($item->contentId === self::CONTENT) {
                    return $item;
                }
                $inside = $find($item->children);
                if ($inside !== null) {
                    return $inside;
                }
            }

            return null;
        };

        return $find($this->service->loadTree($menuId)->items) ?? self::fail('The content has no item in the menu.');
    }

    public function testAPublishedContentGetsItsItemUnderTheParentItAsked(): void
    {
        [$menu, $group] = $this->menu();

        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, $menu, $group, 1)], null);

        self::assertSame('Home Group(Docs page12)', $this->outline($menu));
        self::assertSame([], $this->logs);
    }

    public function testAMenuTheUserMayNotPlaceInIsLeftAsItIsAndSaysSo(): void
    {
        [$menu, $group] = $this->menu('main', 62, 'site_group');

        $this->synchronizer(access: $this->user(['place' => ['mattcch']]))->sync(self::CONTENT, [new Placement(null, $menu, $group, 1)], null);

        self::assertSame('Home Group(Docs)', $this->outline($menu), 'a forged or stale form cannot put a page in the menu of a site that the user does not have');
        self::assertSame('info', $this->logs[0][0]);
        self::assertStringContainsString('left as it is', $this->logs[0][1]);
    }

    public function testPlaceOnOneSiteaccessOfTheSiteOrManageIsEnough(): void
    {
        foreach ([['place' => ['site_ar']], ['manage' => ['site_fr']], ['manage' => true]] as $policies) {
            [$menu, $group] = $this->menu('main'.json_encode($policies), 62, 'site_group');

            $this->synchronizer(access: $this->user($policies))->sync(self::CONTENT, [new Placement(null, $menu, $group, 1)], null);

            self::assertSame('Home Group(Docs page12)', $this->outline($menu), json_encode($policies));
        }
    }

    public function testAPageInTheMenusOfTwoSitesKeepsItsPlaceInTheOtherWhenAnEditorOfOneSiteChangesIt(): void
    {
        [$ours, $ourGroup] = $this->menu('main', 62, 'site_group');
        [$theirs, $theirGroup] = $this->menu('main', 795, 'mattcch_group');
        $both = [new Placement(null, $ours, $ourGroup, 1), new Placement(null, $theirs, $theirGroup, 1)];
        $this->synchronizer()->sync(self::CONTENT, $both, null);
        self::assertSame('Home Group(Docs page12)', $this->outline($theirs));

        // The editor of the site "site" sees only the menus of that site: the form says nothing of the other menu, and the page leaves ours.
        $this->synchronizer(access: $this->user(['place' => ['site']]))->sync(self::CONTENT, [], $both);

        self::assertSame('Home Group(Docs)', $this->outline($ours));
        self::assertSame('Home Group(Docs page12)', $this->outline($theirs), 'the other site is not touched');
    }

    public function testThePublishAgainChangesNothing(): void
    {
        [$menu, $group] = $this->menu();
        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, $menu, $group, 1)], null);
        $version = $this->service->loadTree($menu)->version;

        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, $menu, $group, 1)], [new Placement(null, $menu, $group, 1)]);

        self::assertSame($version, $this->service->loadTree($menu)->version);
    }

    public function testTheEditorTakingTheContentOffAMenuRemovesItsItem(): void
    {
        [$menu, $group] = $this->menu();
        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, $menu, $group, 0)], null);
        $id = $this->itemOfContent($menu)->id;

        $this->synchronizer()->sync(self::CONTENT, [], [new Placement($id, $menu, $group, 0)]);

        self::assertSame('Home Group(Docs)', $this->outline($menu));
    }

    public function testTheContentCanMoveFromOneMenuToAnother(): void
    {
        [$first, $firstGroup] = $this->menu('main', 62);
        [$second, $secondGroup] = $this->menu('menu_footer', 62);
        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, $first, $firstGroup, 0)], null);
        $id = $this->itemOfContent($first)->id;

        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, $second, $secondGroup, 0)], [new Placement($id, $first, $firstGroup, 0)]);

        self::assertSame('Home Group(Docs)', $this->outline($first));
        self::assertSame('Home Group(page12 Docs)', $this->outline($second));
    }

    public function testAMenuThatWasDeletedIsSkippedWithoutAWarning(): void
    {
        [$menu, $group] = $this->menu();

        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, 404, null, 0), new Placement(null, $menu, $group, 0)], null);

        self::assertSame('Home Group(page12 Docs)', $this->outline($menu), 'the other menu is still done');
        self::assertSame([], array_filter($this->logs, static fn (array $log): bool => $log[0] === 'warning'));
    }

    public function testAMenuThatFailsIsLoggedAndTheOthersAreStillDone(): void
    {
        [$broken] = $this->menu('main', 62);
        [$menu, $group] = $this->menu('menu_footer', 62);
        $menus = $this->createMock(MenuService::class);
        $menus->method('loadTree')->willReturnCallback(fn (int $id) => $id === $broken ? throw new RuntimeException('the database is gone') : $this->service->loadTree($id));
        $menus->method('saveTree')->willReturnCallback(fn (int $id, array $items, string $version, ?MenuDraft $header = null) => $this->service->saveTree($id, $items, $version, $header));

        $this->synchronizer($menus)->sync(self::CONTENT, [new Placement(null, $broken, null, 0), new Placement(null, $menu, $group, 0)], null);

        self::assertSame('Home Group(page12 Docs)', $this->outline($menu));
        self::assertCount(1, array_filter($this->logs, static fn (array $log): bool => $log[0] === 'warning'));
    }

    public function testAMenuThatChangedBetweenTheReadAndTheWriteIsReadAgainOnce(): void
    {
        [$menu, $group] = $this->menu();
        $conflicts = 1;
        $menus = $this->createMock(MenuService::class);
        $menus->method('loadTree')->willReturnCallback(fn (int $id) => $this->service->loadTree($id));
        $menus->method('saveTree')->willReturnCallback(function (int $id, array $items, string $version, ?MenuDraft $header = null) use (&$conflicts) {
            if ($conflicts-- > 0) {
                throw new VersionConflict($version, 'other');
            }

            return $this->service->saveTree($id, $items, $version, $header);
        });

        $this->synchronizer($menus)->sync(self::CONTENT, [new Placement(null, $menu, $group, 0)], null);

        self::assertSame('Home Group(page12 Docs)', $this->outline($menu));
        self::assertSame([], $this->logs);
    }

    public function testAMenuThatKeepsChangingIsGivenUpWithAWarning(): void
    {
        [$menu, $group] = $this->menu();
        $menus = $this->createMock(MenuService::class);
        $menus->method('loadTree')->willReturnCallback(fn (int $id) => $this->service->loadTree($id));
        $menus->method('saveTree')->willThrowException(new VersionConflict('a', 'b'));

        $this->synchronizer($menus)->sync(self::CONTENT, [new Placement(null, $menu, $group, 0)], null);

        self::assertSame('Home Group(Docs)', $this->outline($menu));
        self::assertCount(1, array_filter($this->logs, static fn (array $log): bool => $log[0] === 'warning'));
    }

    public function testADeletedContentLeavesEveryMenuThatHadIt(): void
    {
        [$menu, $group] = $this->menu();
        $this->synchronizer()->sync(self::CONTENT, [new Placement(null, $menu, $group, 0)], null);

        $this->synchronizer(null, [$menu])->forget(self::CONTENT);

        self::assertSame('Home Group(Docs)', $this->outline($menu));
        $this->synchronizer(null, [])->forget(self::CONTENT);
        self::assertSame('Home Group(Docs)', $this->outline($menu), 'no menu has it: nothing to do');
    }
}
