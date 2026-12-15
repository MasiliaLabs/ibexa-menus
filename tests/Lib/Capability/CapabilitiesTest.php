<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Capability;

use Ibexa\Contracts\Core\Repository\PermissionResolver;
use Masilia\Contracts\IbexaAi\Os\Capability;
use Masilia\Contracts\IbexaAi\Os\Risk;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Api\ContentSummary;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Capability\MenuAddItemsCapability;
use Masilia\IbexaMenus\Capability\MenuListCapability;
use Masilia\IbexaMenus\Capability\MenuMoveItemCapability;
use Masilia\IbexaMenus\Capability\MenuRemoveItemsCapability;
use Masilia\IbexaMenus\Capability\MenuTreeCapability;
use Masilia\IbexaMenus\Capability\MenuUpdateItemCapability;
use Masilia\IbexaMenus\Edit\ItemArguments;
use Masilia\IbexaMenus\Persistence\DoctrineMenuService;
use Masilia\IbexaMenus\Persistence\Entity\LinkMenuItem;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;
use Masilia\IbexaMenus\Security\MenuAccess;
use Masilia\IbexaMenus\Tests\Support\FakeContentSummaries;
use Masilia\IbexaMenus\Tests\Support\FixedContentReferences;
use Masilia\IbexaMenus\Tests\Support\FixedLanguages;
use Masilia\IbexaMenus\Tests\Support\InMemoryMenuRepository;
use Masilia\IbexaMenus\Tests\Support\Installation;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use Masilia\IbexaMenus\Tests\Support\Permissions;
use Masilia\IbexaMenus\Tests\Support\RecordingInvalidator;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class CapabilitiesTest extends TestCase
{
    private MenusFixture $fixture;
    /** @var array{menu: int, about: int, page: int, group: int, tool: int} */
    private array $ids;

    protected function setUp(): void
    {
        $this->fixture = new MenusFixture();
        $this->ids = $this->fixture->menu('Main', 'main', 62);
        $this->fixture->menu('Footer', 'footer', 313);
    }

    private function everything(): MenuAccess
    {
        return Permissions::all($this->createStub(PermissionResolver::class));
    }

    /** @return array<string, Capability> */
    private function capabilities(?MenuAccess $access = null): array
    {
        $access ??= $this->everything();
        $languages = new FixedLanguages();
        $references = new FixedContentReferences();
        $mapper = new TreeMapper();
        $service = $this->fixture->service;
        $summaries = new FakeContentSummaries([184 => new ContentSummary(184, 'About us', 184, true, false), 12 => new ContentSummary(12, 'Team', 12, true, true)]);

        $all = [
            new MenuListCapability($service, $languages, $access, $mapper),
            new MenuTreeCapability($service, $languages, $access, $mapper, $summaries),
            new MenuAddItemsCapability($service, $languages, $access, $references, Installation::scopes(), new ItemArguments($mapper)),
            new MenuUpdateItemCapability($service, $languages, $access, $references, Installation::scopes()),
            new MenuMoveItemCapability($service, $languages, $access, $references, Installation::scopes()),
            new MenuRemoveItemsCapability($service, $languages, $access, $references, Installation::scopes()),
        ];

        return array_combine(array_map(static fn (Capability $c): string => $c->name(), $all), $all);
    }

    private function capability(string $name): Capability
    {
        return $this->capabilities()[$name];
    }

    /** The names of a menu as a line: "Home,c184[c12],Tools[Docs]" (a content item shows as c<id>). */
    private function outline(?int $menuId = null): string
    {
        return $this->level($this->fixture->service->loadTree($menuId ?? $this->ids['menu'])->items);
    }

    /** @param list<Item> $items */
    private function level(array $items): string
    {
        return implode(',', array_map(fn (Item $i): string => ($i->name->get('eng-GB') ?? 'c'.$i->contentId).($i->children === [] ? '' : '['.$this->level($i->children).']'), $items));
    }

    /** @param array<string, bool|list<string>> $policies */
    private function limited(array $policies, string $name): Capability
    {
        return $this->capabilities(Permissions::access($this->createStub(PermissionResolver::class), $policies))[$name];
    }

    public function testAUserLimitedToOneSiteSeesAndReadsItsMenusOnly(): void
    {
        $user = ['view' => ['site_ar']];

        $list = $this->limited($user, 'menu.list')->execute([]);
        self::assertSame(['Main'], array_column($list->data['menus'], 'name'), 'the footer of the other site is not even listed');

        $footer = $this->fixture->service->findMenu('footer', 313)?->id ?? self::fail('no footer');
        $tree = $this->limited($user, 'menu.tree');
        self::assertNotNull($tree->validate(['menu_id' => $footer]));
        self::assertFalse($tree->execute(['menu_id' => $footer])->success);
        self::assertNull($tree->validate(['menu_id' => $this->ids['menu']]));
        self::assertTrue($tree->execute(['menu_id' => $this->ids['menu']])->success);
    }

    public function testAWriteCapabilityRefusesAMenuOfASiteTheUserDoesNotManageBeforeAnyApproval(): void
    {
        $user = ['view' => true, 'manage' => ['mattcch']];
        $before = $this->outline();

        foreach (['menu.update_item', 'menu.move_item', 'menu.remove_items', 'menu.add_items'] as $name) {
            $capability = $this->limited($user, $name);
            $arguments = ['menu_id' => $this->ids['menu']] + ($name === 'menu.add_items'
                ? ['items' => [['kind' => 'link', 'name' => ['eng-GB' => 'X'], 'url' => ['eng-GB' => '/x']]]]
                : $this->itemsOf($name) + ($name === 'menu.update_item' ? ['name' => ['eng-GB' => 'Docs 2']] : []));

            self::assertStringContainsString('may not change', (string) $capability->validate($arguments), $name);
            $result = $capability->execute($arguments);
            self::assertFalse($result->success, $name);
        }
        self::assertSame($before, $this->outline(), 'nothing was changed');

        $allowed = $this->limited(['view' => true, 'manage' => ['site_fr']], 'menu.update_item');
        self::assertNull($allowed->validate(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['tool'], 'name' => ['eng-GB' => 'Docs 2']]));
    }

    public function testTheSixCapabilitiesAreNamedAfterTheMenuDomainAndHaveTheirRisks(): void
    {
        $risks = array_map(static fn (Capability $c): string => $c->risk()->value, $this->capabilities());

        self::assertSame([
            'menu.list' => 'read',
            'menu.tree' => 'read',
            'menu.add_items' => 'write',
            'menu.update_item' => 'write',
            'menu.move_item' => 'write',
            'menu.remove_items' => 'destructive',
        ], $risks);
    }

    public function testReadsNeedTheViewPolicyAndWritesTheManagePolicy(): void
    {
        foreach ($this->capabilities() as $name => $capability) {
            self::assertSame([['masilia_menu', $capability->risk() === Risk::READ ? 'view' : 'manage']], $capability->requires(), $name);
            self::assertSame('object', $capability->inputSchema()['type'], $name);
            self::assertNotSame('', $capability->summary(), $name);
            self::assertNotEmpty($capability->examples(), $name);
        }
    }

    public function testEveryExampleIsAValidCall(): void
    {
        foreach ($this->capabilities() as $name => $capability) {
            foreach ($capability->examples() as $example) {
                $arguments = $example['arguments'];
                if (isset($arguments['menu_id'])) {
                    $arguments['menu_id'] = $this->ids['menu'];
                }
                if ($name === 'menu.add_items' && isset($arguments['parent_id'])) {
                    $arguments['parent_id'] = $this->ids['about'];
                }
                if (\in_array($name, ['menu.update_item', 'menu.move_item', 'menu.remove_items'], true)) {
                    // The examples name items of the dev menus: here the ids of the fixture stand in for them.
                    $arguments = array_replace($arguments, $this->itemsOf($name));
                    if (isset($arguments['parent_id'])) {
                        $arguments['parent_id'] = $this->ids['group'];
                    }
                }
                self::assertNull($capability->validate($arguments), $name.': '.$example['description']);
            }
        }
    }

    /** @return array<string, mixed> */
    private function itemsOf(string $name): array
    {
        return $name === 'menu.remove_items' ? ['item_ids' => [$this->ids['tool']]] : ['item_id' => $this->ids['tool']];
    }

    public function testListGivesTheMenusAndCanKeepOneType(): void
    {
        $all = $this->capability('menu.list')->execute([])->data;
        $footer = $this->capability('menu.list')->execute(['type' => 'footer'])->data;

        self::assertSame(2, $all['total']);
        $names = array_column($all['menus'], 'name');
        sort($names);
        self::assertSame(['Footer', 'Main'], $names);
        self::assertSame(1, $footer['total']);
        self::assertSame(313, $footer['menus'][0]['rootLocationId']);
    }

    public function testTreeGivesTheItemsWithTheirIdsAndWhatTheyPointAt(): void
    {
        $result = $this->capability('menu.tree')->execute(['menu_id' => $this->ids['menu']]);

        self::assertSame(['link', 'content', 'container'], array_column($result->data['items'], 'kind'));
        self::assertSame($this->ids['about'], $result->data['items'][1]['id']);
        self::assertSame('About us', $result->data['items'][1]['content']['name']);
        self::assertTrue($result->data['items'][1]['children'][0]['content']['hidden']);
        self::assertNotSame('', $result->data['version']);
        self::assertNotNull($this->capability('menu.tree')->validate(['menu_id' => 999]));
    }

    public function testAddingItemsAtTheTopUnderAParentAndAtAPosition(): void
    {
        $add = $this->capability('menu.add_items');

        $result = $add->execute(['menu_id' => $this->ids['menu'], 'items' => [
            ['kind' => 'link', 'name' => ['eng-GB' => 'Blog', 'fre-FR' => 'Blogue'], 'url' => '/blog', 'target' => '_blank'],
        ]]);
        self::assertSame('Home,c184[c12],Tools[Docs],Blog', $this->outline());
        self::assertSame(['new.0'], array_keys($result->data['added']));
        $blog = $this->fixture->service->loadTree($this->ids['menu'])->items[3];
        self::assertSame($result->data['added']['new.0'], $blog->id);
        self::assertSame(['Blog', 'Blogue', '_blank'], [$blog->name->get('eng-GB'), $blog->name->get('fre-FR'), $blog->target]);

        $add->execute(['menu_id' => $this->ids['menu'], 'parent_id' => $this->ids['group'], 'position' => 0, 'items' => [['kind' => 'link', 'name' => 'Mail', 'url' => 'mailto:a@b.org']]]);
        self::assertSame('Home,c184[c12],Tools[Mail,Docs],Blog', $this->outline());

        $add->execute(['menu_id' => $this->ids['menu'], 'position' => 1, 'items' => [['kind' => 'container', 'name' => 'More', 'children' => [['kind' => 'content', 'content_id' => 12]]]]]);
        self::assertSame('Home,More[c12],c184[c12],Tools[Mail,Docs],Blog', $this->outline());
    }

    public function testAddingIsRefusedBeforeApprovalWhenTheCallCannotWork(): void
    {
        $add = $this->capability('menu.add_items');
        $base = ['menu_id' => $this->ids['menu']];

        $problems = [
            'there is no menu' => ['menu_id' => 999, 'items' => [['kind' => 'link', 'name' => 'A', 'url' => '/']]],
            'There is no item 999' => $base + ['parent_id' => 999, 'items' => [['kind' => 'link', 'name' => 'A', 'url' => '/']]],
            'content 4040 does not exist' => $base + ['items' => [['kind' => 'content', 'content_id' => 4040]]],
            'The address must be a path' => $base + ['items' => [['kind' => 'link', 'name' => 'A', 'url' => 'javascript:alert(1)']]],
            'items.0.kind' => $base + ['items' => [['kind' => 'button', 'name' => 'A']]],
        ];
        foreach ($problems as $expected => $arguments) {
            self::assertStringContainsStringIgnoringCase($expected, (string) $add->validate($arguments), $expected);
        }
        self::assertSame('Home,c184[c12],Tools[Docs]', $this->outline(), 'nothing was written');
    }

    public function testUpdatingAnItemChangesOnlyWhatIsGiven(): void
    {
        $update = $this->capability('menu.update_item');

        $update->execute(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['tool'], 'name' => ['fre-FR' => 'Doc'], 'target' => '_blank']);
        $tool = $this->fixture->service->loadTree($this->ids['menu'])->items[2]->children[0];
        self::assertSame(['Docs', 'Doc', '/docs', '_blank'], [$tool->name->get('eng-GB'), $tool->name->get('fre-FR'), $tool->url->get('eng-GB'), $tool->target], 'the other language is kept');

        $update->execute(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['tool'], 'name' => 'Manual', 'target' => null, 'active' => false]);
        $tool = $this->fixture->service->loadTree($this->ids['menu'])->items[2]->children[0];
        self::assertSame(['Manual', 'Manual', null, false], [$tool->name->get('eng-GB'), $tool->name->get('fre-FR'), $tool->target, $tool->active], 'a string is for every language');

        $update->execute(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['tool'], 'name' => ['fre-FR' => '']]);
        self::assertNull($this->fixture->service->loadTree($this->ids['menu'])->items[2]->children[0]->name->get('fre-FR'), 'an empty string removes a language');
    }

    public function testUpdatingAContentItemChangesItsPage(): void
    {
        $this->capability('menu.update_item')->execute(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['about'], 'content_id' => 12]);

        self::assertSame(12, $this->fixture->service->loadTree($this->ids['menu'])->items[1]->contentId);
    }

    public function testUpdatingIsRefusedWhenItCannotWork(): void
    {
        $update = $this->capability('menu.update_item');
        $base = ['menu_id' => $this->ids['menu']];

        self::assertStringContainsString('There is no item 999', (string) $update->validate($base + ['item_id' => 999, 'name' => 'x']));
        self::assertStringContainsString('Nothing to change', (string) $update->validate($base + ['item_id' => $this->ids['tool']]));
        self::assertStringContainsString('not a content item', (string) $update->validate($base + ['item_id' => $this->ids['tool'], 'content_id' => 12]));
        self::assertStringContainsString('does not exist', (string) $update->validate($base + ['item_id' => $this->ids['about'], 'content_id' => 4040]));
        self::assertStringContainsString('url', (string) $update->validate($base + ['item_id' => $this->ids['group'], 'url' => '/x']), 'a group has no address');
        self::assertStringContainsString('url', (string) $update->validate($base + ['item_id' => $this->ids['tool'], 'url' => 'javascript:x']));
    }

    public function testMovingAnItemWithWhatIsUnderIt(): void
    {
        $move = $this->capability('menu.move_item');

        $move->execute(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['about'], 'parent_id' => $this->ids['group']]);
        self::assertSame('Home,Tools[Docs,c184[c12]]', $this->outline());

        $move->execute(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['tool'], 'parent_id' => null, 'position' => 0]);
        self::assertSame('Docs,Home,Tools[c184[c12]]', $this->outline());

        $move->execute(['menu_id' => $this->ids['menu'], 'item_id' => $this->ids['tool'], 'position' => 2]);
        self::assertSame('Home,Tools[c184[c12]],Docs', $this->outline(), 'the parent is kept, the position counts without the item');
    }

    public function testMovingIsRefusedWhenItCannotWork(): void
    {
        $move = $this->capability('menu.move_item');
        $base = ['menu_id' => $this->ids['menu']];

        self::assertStringContainsString('under itself', (string) $move->validate($base + ['item_id' => $this->ids['about'], 'parent_id' => $this->ids['about']]));
        self::assertStringContainsString('under itself', (string) $move->validate($base + ['item_id' => $this->ids['about'], 'parent_id' => $this->ids['page']]), 'not under its own child');
        self::assertStringContainsString('There is no item 999', (string) $move->validate($base + ['item_id' => 999, 'position' => 0]));
        self::assertStringContainsString('There is no item 999', (string) $move->validate($base + ['item_id' => $this->ids['tool'], 'parent_id' => 999]));
        self::assertStringContainsString('Nothing to move', (string) $move->validate($base + ['item_id' => $this->ids['tool']]));
    }

    public function testRemovingTakesTheChildrenOrKeepsThem(): void
    {
        $remove = $this->capability('menu.remove_items');

        $remove->execute(['menu_id' => $this->ids['menu'], 'item_ids' => [$this->ids['about']]]);
        self::assertSame('Home,Tools[Docs]', $this->outline());

        $this->setUp();
        $remove = $this->capability('menu.remove_items');
        $result = $remove->execute(['menu_id' => $this->ids['menu'], 'item_ids' => [$this->ids['group']], 'keep_children' => true]);
        self::assertSame('Home,c184[c12],Docs', $this->outline());
        self::assertSame(4, $result->data['item_count'], 'the group went, its child stayed: 5 items before, 4 after');
    }

    public function testRemovingIsRefusedForAnItemThatIsNotInTheMenu(): void
    {
        self::assertStringContainsString('There is no item 999', (string) $this->capability('menu.remove_items')->validate(['menu_id' => $this->ids['menu'], 'item_ids' => [$this->ids['tool'], 999]]));
    }

    public function testThePreviewSaysWhatChangesWhereWithBeforeAndAfter(): void
    {
        $text = $this->capability('menu.add_items')->preview(['menu_id' => $this->ids['menu'], 'parent_id' => $this->ids['group'], 'items' => [['kind' => 'link', 'name' => 'Mail', 'url' => 'mailto:a@b.org']]])->toApprovalText(Risk::WRITE);

        self::assertStringContainsString('Menu: Main (id '.$this->ids['menu'].', main)', $text);
        self::assertStringContainsString('Change: Add 1 item(s): "Mail" (Link), under "Tools"', $text);
        self::assertStringContainsString('Under "Tools": Docs → Docs, Mail', $text);

        $remove = $this->capability('menu.remove_items')->preview(['menu_id' => $this->ids['menu'], 'item_ids' => [$this->ids['about']]])->toApprovalText(Risk::DESTRUCTIVE);
        self::assertStringContainsString('and the 1 item(s) under them', $remove);
        self::assertStringContainsString('Top level: Home, content 184, Tools → Home, Tools', $remove);
        self::assertStringContainsString('not touched', $remove);
    }

    public function testAMenuChangedAfterItWasReadIsRefusedNotOverwritten(): void
    {
        // The write capability reads the version itself; a conflict can only come between its read and its write.
        $service = $this->fixture->service;
        $conflicting = new readonly class($service) implements \Masilia\Contracts\IbexaMenus\MenuService {
            public function __construct(private \Masilia\Contracts\IbexaMenus\MenuService $inner)
            {
            }

            public function listMenus(): array
            {
                return $this->inner->listMenus();
            }

            public function loadMenu(int $id): \Masilia\Contracts\IbexaMenus\Value\Menu
            {
                return $this->inner->loadMenu($id);
            }

            public function loadMenuByRemoteId(string $remoteId): \Masilia\Contracts\IbexaMenus\Value\Menu
            {
                return $this->inner->loadMenuByRemoteId($remoteId);
            }

            public function findMenu(string $type, int $rootLocationId): ?\Masilia\Contracts\IbexaMenus\Value\Menu
            {
                return $this->inner->findMenu($type, $rootLocationId);
            }

            public function findMenuForScope(string $type, ?string $scope): ?\Masilia\Contracts\IbexaMenus\Value\Menu
            {
                return $this->inner->findMenuForScope($type, $scope);
            }

            public function createMenu(\Masilia\Contracts\IbexaMenus\Value\MenuDraft $draft): \Masilia\Contracts\IbexaMenus\Value\Menu
            {
                return $this->inner->createMenu($draft);
            }

            public function deleteMenu(int $id): void
            {
                $this->inner->deleteMenu($id);
            }

            public function loadTree(int $menuId): \Masilia\Contracts\IbexaMenus\Value\MenuTree
            {
                return $this->inner->loadTree($menuId);
            }

            public function saveTree(int $menuId, array $items, string $baseVersion, ?\Masilia\Contracts\IbexaMenus\Value\MenuDraft $header = null): \Masilia\Contracts\IbexaMenus\Value\SaveResult
            {
                return $this->inner->saveTree($menuId, $items, 'stale-version', $header);
            }
        };
        $remove = new MenuRemoveItemsCapability($conflicting, new FixedLanguages(), $this->everything(), new FixedContentReferences(), Installation::scopes());

        $result = $remove->execute(['menu_id' => $this->ids['menu'], 'item_ids' => [$this->ids['tool']]]);

        self::assertFalse($result->success);
        self::assertStringContainsString('menu.tree', $result->message);
        self::assertSame('Home,c184[c12],Tools[Docs]', $this->outline());
    }

    public function testAnEditedTextForEveryLanguageIsWrittenInTheLanguagesOfTheMenuScope(): void
    {
        // The oldest rows hold a plain text, read as a text for every language; the menu is for the French siteaccess only.
        $repository = new InMemoryMenuRepository();
        $service = new DoctrineMenuService($repository, new FixedLanguages(), new RecordingInvalidator($repository), Installation::scopes());
        $menu = new Menu('Menu fr', 'main', null, null, 'site_fr');
        $legacy = new LinkMenuItem($menu, null, 0);
        $legacy->describe(LocalizedText::of(['eng-GB' => 'x']), LocalizedText::of(['eng-GB' => '/']), null, true);
        (new ReflectionProperty(MenuItem::class, 'name'))->setValue($legacy, 'Accueil');
        $repository->seed($menu, $legacy);

        $update = new MenuUpdateItemCapability($service, new FixedLanguages(), $this->everything(), new FixedContentReferences(), Installation::scopes());
        $result = $update->execute(['menu_id' => (int) $menu->id(), 'item_id' => (int) $legacy->id(), 'name' => ['fre-FR' => 'Bienvenue']]);

        self::assertTrue($result->success, $result->message);
        $item = $service->loadTree((int) $menu->id())->items[0];
        self::assertSame(['fre-FR' => 'Bienvenue'], $item->name->toArray(), 'the text is kept for the language of the scope only, not for English');
    }
}
