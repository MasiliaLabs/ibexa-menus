<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Exchange;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Api\TreeMapper;
use Masilia\IbexaMenus\Exchange\DocumentMapper;
use Masilia\IbexaMenus\Exchange\MenuDocument;
use Masilia\IbexaMenus\Tests\Support\FixedContentReferences;
use Masilia\IbexaMenus\Tests\Support\MenusFixture;
use PHPUnit\Framework\TestCase;

final class DocumentMapperTest extends TestCase
{
    private DocumentMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new DocumentMapper(new FixedContentReferences(), new TreeMapper());
    }

    /** @param array<string, mixed> $data */
    private function document(array $data): MenuDocument
    {
        return MenuDocument::fromArray($data);
    }

    /** @return list<array{string, string}> the problems of an InvalidMenu: path and message */
    private function problems(callable $do): array
    {
        try {
            $do();
        } catch (InvalidMenu $e) {
            return array_map(static fn ($p): array => [$p->path, $p->message], $e->problems);
        }
        self::fail('The document was accepted.');
    }

    public function testATextThatIsAStringIsForEveryLanguageAndAnObjectKeepsItsLanguages(): void
    {
        $drafts = $this->mapper->items($this->document(['items' => [
            ['kind' => 'link', 'name' => 'Home', 'url' => '/', 'target' => '_blank', 'active' => false],
            ['kind' => 'link', 'name' => ['eng-GB' => 'About', 'fre-FR' => 'À propos'], 'url' => ['eng-GB' => '/about']],
        ]]));

        self::assertSame([ItemKind::Link, ['*' => 'Home'], ['*' => '/'], '_blank', false], [$drafts[0]->kind, $drafts[0]->name->toArray(), $drafts[0]->url->toArray(), $drafts[0]->target, $drafts[0]->active]);
        self::assertSame(['eng-GB' => 'About', 'fre-FR' => 'À propos'], $drafts[1]->name->toArray());
        self::assertTrue($drafts[1]->active, 'active is true unless the document says otherwise');
    }

    public function testAContentIsNamedByRemoteIdOrById(): void
    {
        $drafts = $this->mapper->items($this->document(['items' => [
            ['kind' => 'content', 'content' => ['remote_id' => 'about'], 'children' => [['kind' => 'content', 'content' => ['id' => 99]]]],
        ]]));

        self::assertSame(184, $drafts[0]->contentId);
        self::assertSame(99, $drafts[0]->children[0]->contentId);
    }

    public function testAContentThatIsNotFoundIsReportedWithItsPath(): void
    {
        $problems = $this->problems(fn () => $this->mapper->items($this->document(['items' => [
            ['kind' => 'link', 'name' => 'A', 'url' => '/'],
            ['kind' => 'container', 'name' => 'G', 'children' => [['kind' => 'content', 'content' => ['remote_id' => 'nope']]]],
        ]])));

        self::assertSame([['items.1.children.0.content', 'No content has the remote id "nope".']], $problems);
    }

    public function testTheRulesOfTheApiApplyWithTheSamePaths(): void
    {
        $problems = $this->problems(fn () => $this->mapper->items($this->document(['items' => [['kind' => 'button', 'name' => 'x']]])));

        self::assertSame('items.0.kind', $problems[0][0]);
    }

    public function testAnItemWithTheRemoteIdOfAnExistingItemIsThatItemAndTheOthersAreNew(): void
    {
        $fixture = new MenusFixture();
        $ids = $fixture->menu('Main', 'main', 62);
        $tree = $fixture->service->loadTree($ids['menu']);
        $tools = $tree->items[2];
        self::assertInstanceOf(Item::class, $tools);

        $drafts = $this->mapper->items($this->document(['items' => [
            ['remote_id' => $tools->remoteId, 'kind' => 'container', 'name' => 'Tools'],
            ['remote_id' => 'brand-new', 'kind' => 'link', 'name' => 'New', 'url' => '/new'],
        ]]), $tree);

        self::assertSame([$tools->id, null, null], [$drafts[0]->id, $drafts[0]->key, $drafts[0]->remoteId]);
        self::assertSame([null, 'brand-new', 'brand-new'], [$drafts[1]->id, $drafts[1]->key, $drafts[1]->remoteId]);
    }

    public function testNoItemsInTheDocumentKeepsTheItemsTheMenuHas(): void
    {
        $fixture = new MenusFixture();
        $ids = $fixture->menu('Main', 'main', 62);
        $tree = $fixture->service->loadTree($ids['menu']);

        $kept = $this->mapper->items($this->document(['name' => 'Renamed']), $tree);

        self::assertCount(3, $kept);
        self::assertSame([$ids['about'], $ids['page']], [$kept[1]->id, $kept[1]->children[0]->id]);
        self::assertSame(184, $kept[1]->contentId);
        self::assertSame([], $this->mapper->items($this->document([])), 'a menu that does not exist has none');
        self::assertSame([], $this->mapper->items($this->document(['items' => []]), $tree), 'an empty list empties the menu');
    }

    public function testTheHeaderOfANewMenu(): void
    {
        $draft = $this->mapper->header($this->document(['name' => ' Main ', 'type' => 'main', 'remote_id' => 'main-menu', 'root_location_remote_id' => 'home']));

        self::assertSame(['Main', 'main', 62, 'main-menu'], [$draft->name, $draft->type, $draft->rootLocationId, $draft->remoteId]);
        self::assertSame(313, $this->mapper->header($this->document(['name' => 'M', 'root_location_id' => 313]))->rootLocationId);
        self::assertNull($this->mapper->header($this->document(['name' => 'M']))->rootLocationId, 'every site');
    }

    public function testTheHeaderOfAMenuWithAScope(): void
    {
        $site = $this->mapper->header($this->document(['name' => 'M', 'scope' => 'site_group', 'root_location_id' => 313]));
        $every = $this->mapper->header($this->document(['name' => 'M', 'scope' => null]));

        self::assertSame(['site_group', null], [$site->scope, $site->rootLocationId], 'the root follows from the scope: the one of the document is ignored');
        self::assertSame([null, null], [$every->scope, $every->rootLocationId]);
        self::assertSame('menu.scope', $this->problems(fn () => $this->mapper->header($this->document(['name' => 'M', 'scope' => 12])))[0][0]);
    }

    public function testAnUpdateKeepsTheScopeUnlessTheDocumentSaysAScopeOrARoot(): void
    {
        $existing = new Menu(7, 'the-remote-id', 'Main', 'main', 62, 3, 'site_group');

        self::assertSame('site_group', $this->mapper->header($this->document(['name' => 'Other']), $existing)->scope);
        self::assertSame('site_ar', $this->mapper->header($this->document(['scope' => 'site_ar']), $existing)->scope);
        self::assertNull($this->mapper->header($this->document(['scope' => null]), $existing)->scope);
        $legacy = $this->mapper->header($this->document(['root_location_id' => 313]), $existing);
        self::assertSame([null, 313], [$legacy->scope, $legacy->rootLocationId], 'a root alone is a menu of before the scopes');
    }

    public function testAMenuNeedsAName(): void
    {
        self::assertSame('menu.name', $this->problems(fn () => $this->mapper->header($this->document(['type' => 'main'])))[0][0]);
    }

    public function testARootThatIsNotFoundIsReported(): void
    {
        $problems = $this->problems(fn () => $this->mapper->header($this->document(['name' => 'M', 'root_location_remote_id' => 'nowhere'])));

        self::assertSame([['menu.root_location_remote_id', 'No location has the remote id "nowhere".']], $problems);
    }

    public function testTheHeaderOfAnUpdateKeepsWhatTheDocumentDoesNotSay(): void
    {
        $existing = new Menu(7, 'the-remote-id', 'Main', 'main', 62, 3);

        $same = $this->mapper->header($this->document(['items' => []]), $existing);
        self::assertSame(['Main', 'main', 62, 'the-remote-id'], [$same->name, $same->type, $same->rootLocationId, $same->remoteId]);

        $changed = $this->mapper->header($this->document(['name' => 'Other', 'type' => null, 'root_location_id' => null, 'remote_id' => 'ignored']), $existing);
        self::assertSame(['Other', null, null, 'the-remote-id'], [$changed->name, $changed->type, $changed->rootLocationId, $changed->remoteId], 'null clears; the remote id of a menu is not changed');
    }

    public function testADocumentGoesThroughTheServiceAndComesBackWithTheSameIds(): void
    {
        $fixture = new MenusFixture();
        $menu = $fixture->service->createMenu($this->mapper->header($this->document(['name' => 'Main', 'type' => 'main', 'root_location_remote_id' => 'home'])));
        $items = [
            ['remote_id' => 'home-link', 'kind' => 'link', 'name' => 'Home', 'url' => '/'],
            ['remote_id' => 'about', 'kind' => 'content', 'content' => ['remote_id' => 'about'], 'children' => [['remote_id' => 'team', 'kind' => 'content', 'content' => ['remote_id' => 'team']]]],
        ];

        $tree = $fixture->service->loadTree($menu->id);
        $fixture->service->saveTree($menu->id, $this->mapper->items($this->document(['items' => $items]), $tree), $tree->version);
        $first = $fixture->service->loadTree($menu->id);

        $tree = $fixture->service->loadTree($menu->id);
        $items[0]['name'] = ['eng-GB' => 'Start'];
        array_pop($items[1]['children']);
        $fixture->service->saveTree($menu->id, $this->mapper->items($this->document(['items' => $items]), $tree), $tree->version);
        $second = $fixture->service->loadTree($menu->id);

        self::assertSame(['home-link', 'about'], [$first->items[0]->remoteId, $first->items[1]->remoteId]);
        self::assertSame([$first->items[0]->id, $first->items[1]->id], [$second->items[0]->id, $second->items[1]->id], 'matched by remote id: the ids stay');
        self::assertSame('Start', $second->items[0]->name->get('eng-GB'));
        self::assertSame([], $second->items[1]->children, 'what the document leaves out is removed');
        self::assertSame(184, $second->items[1]->contentId);
        self::assertInstanceOf(ItemDraft::class, $this->mapper->items($this->document(['items' => $items]))[0]);
    }
}
