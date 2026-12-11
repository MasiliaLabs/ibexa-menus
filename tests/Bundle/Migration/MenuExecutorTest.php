<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Bundle\Migration;

use Kaliop\IbexaMigrationBundle\API\Exception\InvalidStepDefinitionException;
use Kaliop\IbexaMigrationBundle\API\Exception\MigrationBundleException;
use Kaliop\IbexaMigrationBundle\API\Value\MigrationStep;
use Kaliop\IbexaMigrationBundle\Core\ReferenceResolver\CustomReferenceResolver;
use Masilia\Bundle\IbexaMenus\Migration\MenuExecutor;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Exchange\DocumentMapper;
use Masilia\IbexaMenus\Tests\Support\FixedContentReferences;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The step is run through its own methods: what `execute()` adds (the admin login, `mode`) is the migration bundle's.
 */
final class MenuExecutorTest extends TestCase
{
    private MenusFixture $fixture;
    private CustomReferenceResolver $references;
    private MenuExecutor $executor;

    protected function setUp(): void
    {
        $this->fixture = new MenusFixture();
        $this->references = new CustomReferenceResolver();
        $contents = new FixedContentReferences();
        $this->executor = new MenuExecutor($this->fixture->service, new DocumentMapper($contents, new TreeMapper()), $contents);
        $this->executor->setReferenceResolver($this->references);
    }

    /** @param array<string, mixed> $dsl */
    private function step(string $mode, array $dsl): mixed
    {
        return (new ReflectionMethod($this->executor, $mode))->invoke($this->executor, new MigrationStep('menu', ['mode' => $mode] + $dsl));
    }

    /** @return list<string> the names of the menus */
    private function menus(): array
    {
        return array_map(static fn (Menu $menu): string => $menu->name, $this->fixture->service->listMenus());
    }

    public function testTheStepIsTheMenuStepWithTheFourActions(): void
    {
        self::assertSame(['menu'], $this->executor->supportedTypes());
    }

    public function testAMenuIsCreatedWithItsItemsAndTheReferencesAreSet(): void
    {
        $menu = $this->step('create', [
            'name' => 'Main',
            'menu_type' => 'main',
            'root_location_remote_id' => 'home',
            'remote_id' => 'main-menu',
            'items' => [
                ['remote_id' => 'home', 'kind' => 'link', 'name' => ['eng-GB' => 'Home'], 'url' => '/'],
                ['remote_id' => 'about', 'kind' => 'content', 'content' => ['remote_id' => 'about'], 'children' => [['kind' => 'container', 'name' => 'More']]],
            ],
            'references' => [['identifier' => 'menu_id', 'attribute' => 'id'], ['identifier' => 'menu_remote', 'attribute' => 'remote_id'], ['identifier' => 'menu_root', 'attribute' => 'root_location_id'], ['identifier' => 'menu_items', 'attribute' => 'item_count']],
        ]);

        self::assertInstanceOf(Menu::class, $menu);
        self::assertSame(['Main', 'main', 62, 'main-menu', 3], [$menu->name, $menu->type, $menu->rootLocationId, $menu->remoteId, $menu->itemCount]);
        self::assertSame([$menu->id, 'main-menu', 62, 3], [$this->references->getReferenceValue('reference:menu_id'), $this->references->getReferenceValue('reference:menu_remote'), $this->references->getReferenceValue('reference:menu_root'), $this->references->getReferenceValue('reference:menu_items')]);
        $tree = $this->fixture->service->loadTree($menu->id);
        self::assertSame(['home', 'about'], [$tree->items[0]->remoteId, $tree->items[1]->remoteId]);
        self::assertSame(184, $tree->items[1]->contentId);
    }

    public function testAMenuWithoutItemsIsCreatedEmptyAndTheNameCanBeAReference(): void
    {
        $this->references->addReference('title', 'From a reference');

        $menu = $this->step('create', ['name' => 'reference:title']);

        self::assertSame('From a reference', $menu->name);
        self::assertSame([], $this->fixture->service->loadTree($menu->id)->items);
    }

    public function testAMenuNeedsANameAndItsOwnRulesApply(): void
    {
        try {
            $this->step('create', ['menu_type' => 'main']);
            self::fail('A menu without a name was created.');
        } catch (InvalidStepDefinitionException) {
        }

        $this->step('create', ['name' => 'A', 'menu_type' => 'main', 'root_location_id' => 62]);
        $this->expectException(MigrationBundleException::class);
        $this->expectExceptionMessageMatches('/type|root|already|exists/i');
        $this->step('create', ['name' => 'B', 'menu_type' => 'main', 'root_location_id' => 62]);
    }

    public function testAnItemThatCannotBeResolvedLeavesNoMenu(): void
    {
        try {
            $this->step('create', ['name' => 'Main', 'items' => [['kind' => 'content', 'content' => ['remote_id' => 'nowhere']]]]);
            self::fail('The menu was created.');
        } catch (MigrationBundleException $e) {
            self::assertStringContainsString('items.0.content', $e->getMessage());
        }
        self::assertSame([], $this->menus());
    }

    public function testAMenuWhoseItemsAreRefusedByTheMenuServiceIsNotLeftHalfMade(): void
    {
        try {
            $this->step('create', ['name' => 'Main', 'items' => [['kind' => 'link', 'name' => 'Bad', 'url' => 'javascript:alert(1)']]]);
            self::fail('The menu was created.');
        } catch (MigrationBundleException $e) {
            self::assertStringContainsString('items.0.url', $e->getMessage());
        }

        self::assertSame([], $this->menus(), 'the menu that was created for it is removed');
    }

    public function testAMenuIsFoundByIdByRemoteIdOrByItsTypeAndSite(): void
    {
        $ids = $this->fixture->menu('Main', 'main', 62);
        $this->fixture->menu('Other site', 'main', 313);

        foreach ([['id' => $ids['menu']], ['remote_id' => $this->fixture->service->loadMenu($ids['menu'])->remoteId], ['type' => 'main', 'root_location_remote_id' => 'home'], ['type' => 'main', 'root_location_id' => 62]] as $index => $match) {
            self::assertSame($ids['menu'], $this->step('load', ['match' => $match, 'references' => [['identifier' => 'found'.$index, 'attribute' => 'name']]])->id, json_encode($match));
        }
        self::assertSame('Main', $this->references->getReferenceValue('reference:found3'));
    }

    public function testAMenuForAScopeIsCreatedFoundAndAReferenceGivesItsScope(): void
    {
        $created = $this->step('create', ['name' => 'Arabic', 'menu_type' => 'main', 'scope' => 'site_ar', 'references' => [['identifier' => 'scope', 'attribute' => 'scope']]]);
        $this->fixture->menu('Every site', 'main', null);

        self::assertSame('site_ar', $created->scope);
        self::assertSame('site_ar', $this->references->getReferenceValue('reference:scope'));
        self::assertSame($created->id, $this->step('load', ['match' => ['type' => 'main', 'scope' => 'site_ar']])->id);
        self::assertSame('Every site', $this->step('load', ['match' => ['type' => 'main', 'scope' => null]])->name, 'null is every site');
        $this->step('update', ['match' => ['type' => 'main', 'scope' => 'site_ar'], 'scope' => 'site_fr']);
        self::assertSame('site_fr', $this->fixture->service->loadMenu($created->id)->scope);
    }

    public function testAMenuThatIsNotFoundOrAMatchThatSaysNothingIsAnError(): void
    {
        $this->fixture->menu('Main', 'main', 62);

        foreach ([['id' => 4040], ['remote_id' => 'nope'], ['type' => 'main', 'root_location_id' => 999], ['type' => 'footer', 'root_location_id' => 62], ['type' => 'main', 'root_location_remote_id' => 'nowhere']] as $match) {
            try {
                $this->step('load', ['match' => $match]);
                self::fail('Found '.json_encode($match));
            } catch (MigrationBundleException $e) {
                self::assertStringContainsString('No menu matches', $e->getMessage());
            }
        }
        foreach ([[], ['match' => []], ['match' => ['type' => 'main']]] as $dsl) {
            try {
                $this->step('load', $dsl);
                self::fail('A step with no usable match was run.');
            } catch (InvalidStepDefinitionException $e) {
                self::assertStringContainsString('match', $e->getMessage());
            }
        }
    }

    public function testAnUpdateChangesWhatItSaysAndLeavesTheRest(): void
    {
        $ids = $this->fixture->menu('Main', 'main', 62);
        $before = $this->fixture->service->loadTree($ids['menu']);

        $menu = $this->step('update', ['match' => ['id' => $ids['menu']], 'name' => 'Renamed']);

        self::assertSame(['Renamed', 'main', 62], [$menu->name, $menu->type, $menu->rootLocationId]);
        $after = $this->fixture->service->loadTree($ids['menu']);
        self::assertEquals($before->items, $after->items, 'with no items in the step the tree is as it was');
    }

    public function testAnUpdateWithItemsReplacesThemAndKeepsTheIdsOfTheItemsItMatches(): void
    {
        $this->step('create', ['name' => 'Main', 'menu_type' => 'main', 'root_location_id' => 62, 'items' => [
            ['remote_id' => 'a', 'kind' => 'link', 'name' => 'A', 'url' => '/a'],
            ['remote_id' => 'b', 'kind' => 'link', 'name' => 'B', 'url' => '/b'],
        ]]);
        $first = $this->fixture->service->loadTree($this->fixture->service->findMenu('main', 62)?->id ?? 0);

        $menu = $this->step('update', ['match' => ['type' => 'main', 'root_location_remote_id' => 'home'], 'items' => [
            ['remote_id' => 'b', 'kind' => 'link', 'name' => 'B2', 'url' => '/b'],
            ['remote_id' => 'c', 'kind' => 'link', 'name' => 'C', 'url' => '/c'],
        ]]);

        $tree = $this->fixture->service->loadTree($menu->id);
        self::assertSame(['b', 'c'], [$tree->items[0]->remoteId, $tree->items[1]->remoteId]);
        self::assertSame($first->items[1]->id, $tree->items[0]->id, 'b is the item it was');
        self::assertSame('B2', $tree->items[0]->name->get('eng-GB'));
        self::assertCount(2, $tree->items, 'a is left out: it is removed');
    }

    public function testAMenuIsDeletedAndItsReferencesAreKept(): void
    {
        $ids = $this->fixture->menu('Main', 'main', 62);

        $this->step('delete', ['match' => ['id' => $ids['menu']], 'references' => [['identifier' => 'gone', 'attribute' => 'id']]]);

        self::assertSame([], $this->menus());
        self::assertSame($ids['menu'], $this->references->getReferenceValue('reference:gone'));
    }

    public function testAReferenceToAnAttributeThatDoesNotExistIsRefused(): void
    {
        $this->expectException(InvalidStepDefinitionException::class);

        $this->step('create', ['name' => 'Main', 'references' => [['identifier' => 'x', 'attribute' => 'colour']]]);
    }
}
