<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Api;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\IbexaMenus\Api\ContentSummary;
use Masilia\IbexaMenus\Api\TreeMapper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TreeMapperTest extends TestCase
{
    private TreeMapper $mapper;

    protected function setUp(): void
    {
        $this->mapper = new TreeMapper();
    }

    /** @return list<string> the paths of the problems */
    private function paths(callable $call): array
    {
        try {
            $call();
        } catch (InvalidMenu $e) {
            return array_map(static fn ($problem): string => $problem->path, $e->problems);
        }
        self::fail('InvalidMenu expected.');
    }

    public function testTheTreeIsGivenWithTextsForEveryLanguageAndTheStateOfTheContent(): void
    {
        $page = new Item(3, 'r3', ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, 12);
        $gone = new Item(4, 'r4', ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, 99);
        $legacy = new Item(2, 'r2', ItemKind::Container, LocalizedText::of(['*' => 'Group']), LocalizedText::empty(), null, true, null, [$page, $gone]);
        $tree = new MenuTree(new Menu(1, 'rm', 'Main', 'main', 62, 4), 'v1', [$legacy]);

        $data = $this->mapper->tree($tree, ['eng-GB', 'fre-FR'], [12 => new ContentSummary(12, 'About', 184, true, true)]);

        self::assertSame('v1', $data['version']);
        self::assertSame(4, $data['menu']['itemCount']);
        $group = $data['items'][0];
        self::assertSame('container', $group['kind']);
        self::assertEquals((object) ['eng-GB' => 'Group', 'fre-FR' => 'Group'], $group['name'], 'A legacy name fills every language tab.');
        self::assertSame(['id' => 12, 'name' => 'About', 'locationId' => 184, 'available' => true, 'hidden' => true], $group['children'][0]['content']);
        self::assertFalse($group['children'][1]['content']['available'], 'A content that is gone is shown as unavailable.');
        self::assertNull($group['content']);
        self::assertSame('{}', json_encode($group['url']), 'No text is an object, not a list.');
    }

    public function testTheIdsOfTheContentsAreFoundInTheWholeTree(): void
    {
        $leaf = new Item(3, 'r3', ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, 12);
        $group = new Item(2, 'r2', ItemKind::Container, LocalizedText::empty(), LocalizedText::empty(), null, true, null, [$leaf]);
        $top = new Item(1, 'r1', ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, 7);

        self::assertSame([12, 7], TreeMapper::contentIds([$group, $top]));
    }

    public function testADraftTreeIsReadWithTheNullsAndTheNesting(): void
    {
        $drafts = $this->mapper->drafts([
            ['kind' => 'container', 'id' => 5, 'name' => ['eng-GB' => 'Group', 'fre-FR' => ' '], 'children' => [
                ['kind' => 'content', 'key' => 'new-1', 'contentId' => 12, 'target' => '_blank', 'active' => false],
                ['kind' => 'link', 'name' => ['eng-GB' => 'Docs'], 'url' => ['eng-GB' => 'https://x.test'], 'remoteId' => 'abc', 'target' => ''],
            ]],
        ]);

        self::assertCount(1, $drafts);
        self::assertSame(5, $drafts[0]->id);
        self::assertSame(['eng-GB' => 'Group'], $drafts[0]->name->toArray(), 'A blank text is no text.');
        [$content, $link] = $drafts[0]->children;
        self::assertSame([12, 'new-1', '_blank', false], [$content->contentId, $content->key, $content->target, $content->active]);
        self::assertNull($link->target, 'An empty target clears it.');
        self::assertSame('abc', $link->remoteId);
        self::assertTrue($link->active);
    }

    /** @return iterable<string, array{mixed, list<string>}> */
    public static function badDrafts(): iterable
    {
        yield 'not a list' => [['a' => 1], ['items']];
        yield 'an object that is a string' => [null, ['items']];
        yield 'an item that is a string' => [['x'], ['items.0']];
        yield 'unknown kind' => [[['kind' => 'menu']], ['items.0.kind']];
        yield 'no kind' => [[[]], ['items.0.kind']];
        yield 'text of a language that is not a string' => [[['kind' => 'link', 'name' => ['eng-GB' => 3]]], ['items.0.name.eng-GB']];
        yield 'a text that is a list' => [[['kind' => 'link', 'name' => ['a']]], ['items.0.name']];
        yield 'a text that is a string' => [[['kind' => 'link', 'url' => '/x']], ['items.0.url']];
        yield 'id as text' => [[['kind' => 'link', 'id' => '5']], ['items.0.id']];
        yield 'active as text' => [[['kind' => 'link', 'active' => 'yes']], ['items.0.active']];
        yield 'children not a list' => [[['kind' => 'container', 'children' => ['a' => []]]], ['items.0.children']];
        yield 'deep problem' => [[['kind' => 'container', 'children' => [['kind' => 'link', 'contentId' => 'x']]]], ['items.0.children.0.contentId']];
        yield 'two problems' => [[['kind' => 'zzz'], ['kind' => 'link', 'target' => 3]], ['items.0.kind', 'items.1.target']];
    }

    /**
     * @param list<string> $paths
     */
    #[DataProvider('badDrafts')]
    public function testWhatIsNotADraftTreeIsReportedWithItsPath(mixed $items, array $paths): void
    {
        self::assertSame($paths, $this->paths(fn () => $this->mapper->drafts($items)));
    }

    public function testTheHeaderIsReadAndTrimmed(): void
    {
        $header = $this->mapper->header(['name' => '  Main  ', 'type' => 'main', 'rootLocationId' => 62, 'remoteId' => '']);

        self::assertSame(['Main', 'main', 62, null], [$header->name, $header->type, $header->rootLocationId, $header->remoteId]);
        $header = $this->mapper->header(['name' => 'Footer', 'type' => '']);
        self::assertNull($header->type);
        self::assertNull($header->rootLocationId);
    }

    public function testABadHeaderIsReportedWithItsPaths(): void
    {
        self::assertSame(['menu.name', 'menu.type', 'menu.rootLocationId'], $this->paths(fn () => $this->mapper->header(['name' => 3, 'type' => 4, 'rootLocationId' => '62'])));
        self::assertSame(['menu'], $this->paths(fn () => $this->mapper->header('x')));
    }
}
