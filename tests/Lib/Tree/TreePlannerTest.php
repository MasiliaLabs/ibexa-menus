<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Tree;

use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\IbexaMenus\Tree\TreePlanner;
use Masilia\IbexaMenus\Tree\TreeVersion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TreePlannerTest extends TestCase
{
    private const array LANGUAGES = ['eng-GB', 'fre-FR'];

    private function planner(): TreePlanner
    {
        return new TreePlanner(self::LANGUAGES);
    }

    /** @param list<Item> $children */
    private function item(int $id, ItemKind $kind = ItemKind::Link, string $name = 'Item', array $children = [], ?int $contentId = null, string $url = '/'): Item
    {
        return new Item(
            $id,
            'remote-'.$id,
            $kind,
            LocalizedText::of(['eng-GB' => $name]),
            $kind === ItemKind::Link ? LocalizedText::of(['eng-GB' => $url]) : LocalizedText::empty(),
            null,
            true,
            $contentId,
            $children,
        );
    }

    /** @param list<ItemDraft> $children */
    private function link(string $name = 'Link', string $url = '/', ?int $id = null, array $children = [], ?string $key = null): ItemDraft
    {
        return new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => $name]), LocalizedText::of(['eng-GB' => $url]), id: $id, key: $key, children: $children);
    }

    /** @return list<string> the paths of the problems */
    private function problems(callable $plan): array
    {
        try {
            $plan();
        } catch (InvalidMenu $e) {
            return array_map(static fn ($problem): string => $problem->path, $e->problems);
        }
        self::fail('The tree was accepted.');
    }

    public function testPositionZeroIsWritten(): void
    {
        $plan = $this->planner()->plan([], [$this->link('A'), $this->link('B', children: [$this->link('B1'), $this->link('B2')]), $this->link('C')]);

        self::assertSame([0, 1, 2], array_map(static fn ($item): int => $item->position, $plan->items));
        self::assertSame([0, 1], array_map(static fn ($item): int => $item->position, $plan->items[1]->children));
        self::assertSame([], $plan->removedIds);
    }

    public function testNullClearsNameUrlTarget(): void
    {
        $current = [
            new Item(1, 'r1', ItemKind::Content, LocalizedText::of(['eng-GB' => 'Override']), LocalizedText::empty(), '_blank', true, 12),
            new Item(2, 'r2', ItemKind::Link, LocalizedText::of(['eng-GB' => 'Link']), LocalizedText::of(['eng-GB' => '/x']), '_blank', true, null),
        ];
        $plan = $this->planner()->plan($current, [
            new ItemDraft(ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), target: null, id: 1),
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'Link']), LocalizedText::empty(), target: '', id: 2),
        ]);

        self::assertTrue($plan->items[0]->name->isEmpty(), 'The override of the name of a content is cleared.');
        self::assertNull($plan->items[0]->target);
        self::assertSame(12, $plan->items[0]->contentId, 'A content item that does not say its content keeps it.');
        self::assertTrue($plan->items[1]->url->isEmpty());
        self::assertNull($plan->items[1]->target, 'An empty target is no target.');
    }

    public function testRemovedNodesAreDeletedAfterReparenting(): void
    {
        $current = [$this->item(1, children: [$this->item(2, children: [$this->item(3)])]), $this->item(4)];

        $plan = $this->planner()->plan($current, [$this->link('C', id: 3), $this->link('D', id: 4)]);

        self::assertSame([3, 4], array_map(static fn ($item): ?int => $item->id, $plan->items));
        self::assertEqualsCanonicalizing([1, 2], $plan->removedIds);
    }

    public function testACycleIsAProblemWithItsPath(): void
    {
        $current = [$this->item(1, children: [$this->item(2)])];

        $paths = $this->problems(fn () => $this->planner()->plan($current, [$this->link(id: 1, children: [$this->link(id: 2, children: [$this->link(id: 1)])])]));

        self::assertSame(['items.0.children.0.children.0.id'], $paths);
    }

    public function testAnItemInTheTreeTwiceOrNotInTheMenuIsRefused(): void
    {
        $current = [$this->item(1), $this->item(2)];

        self::assertSame(['items.1.id'], $this->problems(fn () => $this->planner()->plan($current, [$this->link(id: 1), $this->link(id: 1)])));
        self::assertSame(['items.0.id'], $this->problems(fn () => $this->planner()->plan($current, [$this->link(id: 99)])));
    }

    /** @return iterable<string, array{string}> */
    public static function refusedUrls(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'javascript in capitals' => ['JaVaScRiPt:alert(1)'];
        yield 'javascript with a tab inside' => ["java\tscript:alert(1)"];
        yield 'javascript after a newline' => ["\njavascript:alert(1)"];
        yield 'data' => ['data:text/html;base64,PHNjcmlwdD4='];
        yield 'vbscript' => ['vbscript:msgbox(1)'];
        yield 'a relative path with no slash' => ['contact'];
        yield 'a space inside' => ['/a b'];
        yield 'file' => ['file:///etc/passwd'];
    }

    #[DataProvider('refusedUrls')]
    public function testJavascriptAndOtherSchemesAreRefused(string $url): void
    {
        self::assertSame(['items.0.url.eng-GB'], $this->problems(fn () => $this->planner()->plan([], [$this->link(url: $url)])));
    }

    /** @return iterable<string, array{string}> */
    public static function allowedUrls(): iterable
    {
        yield 'root' => ['/'];
        yield 'path' => ['/about/team?x=1#top'];
        yield 'anchor' => ['#contact'];
        yield 'https' => ['https://example.org/a'];
        yield 'http in capitals' => ['HTTP://example.org'];
        yield 'mail' => ['mailto:hello@example.org'];
        yield 'phone' => ['tel:+212600000000'];
        yield 'empty' => [''];
    }

    #[DataProvider('allowedUrls')]
    public function testPathsAnchorsAndTheFourSchemesAreAllowed(string $url): void
    {
        $plan = $this->planner()->plan([], [$this->link(url: $url)]);

        self::assertCount(1, $plan->items);
    }

    public function testATextForEveryLanguageIsWrittenToEachLanguage(): void
    {
        $plan = $this->planner()->plan([], [new ItemDraft(ItemKind::Container, LocalizedText::fromStorage('Quick links'), LocalizedText::empty())]);

        self::assertSame('{"eng-GB":"Quick links","fre-FR":"Quick links"}', $plan->items[0]->name->toStorage());

        self::assertSame(['items.0.name'], $this->problems(fn () => (new TreePlanner([]))->plan([], [new ItemDraft(ItemKind::Container, LocalizedText::fromStorage('Quick links'), LocalizedText::empty())])));
    }

    public function testALinkAndAGroupNeedAName(): void
    {
        $paths = $this->problems(fn () => $this->planner()->plan([], [
            new ItemDraft(ItemKind::Link, LocalizedText::empty(), LocalizedText::empty()),
            new ItemDraft(ItemKind::Container, LocalizedText::empty(), LocalizedText::empty()),
            new ItemDraft(ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), contentId: 5),
        ]));

        self::assertSame(['items.0.name', 'items.1.name'], $paths, 'A content item without a name takes the name of its content.');
    }

    public function testEachLanguageOfAnItemMayHave255CharactersOfNameAndNotOneMore(): void
    {
        // Characters, not bytes: "é" is one. The limit is per language: the column is a TEXT that holds them all.
        self::assertCount(1, $this->planner()->plan([], [$this->link(str_repeat('é', 255))])->items);
        self::assertSame(['items.0.name'], $this->problems(fn () => $this->planner()->plan([], [$this->link(str_repeat('é', 256))])));

        $two = new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => str_repeat('a', 255), 'fre-FR' => str_repeat('b', 255)]), LocalizedText::of(['eng-GB' => '/']));
        self::assertCount(1, (new TreePlanner(['eng-GB', 'fre-FR']))->plan([], [$two])->items, 'two long languages together are no longer too much');
    }

    public function testEachLanguageOfAnAddressMayHave2048Characters(): void
    {
        $link = static fn (int $length): ItemDraft => new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'L']), LocalizedText::of(['eng-GB' => '/'.str_repeat('a', $length - 1)]));

        self::assertCount(1, $this->planner()->plan([], [$link(2048)])->items);
        self::assertSame(['items.0.url'], $this->problems(fn () => $this->planner()->plan([], [$link(2049)])));
    }

    public function testAContentItemNeedsItsContentAndOnlyItDoes(): void
    {
        $paths = $this->problems(fn () => $this->planner()->plan([], [
            new ItemDraft(ItemKind::Content, LocalizedText::empty(), LocalizedText::empty()),
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'L']), LocalizedText::empty(), contentId: 5),
            new ItemDraft(ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), contentId: 0),
        ]));

        self::assertSame(['items.0.contentId', 'items.1.contentId', 'items.2.contentId'], $paths);
    }

    public function testTheKindOfAnExistingItemCannotChange(): void
    {
        $paths = $this->problems(fn () => $this->planner()->plan([$this->item(1)], [
            new ItemDraft(ItemKind::Container, LocalizedText::of(['eng-GB' => 'G']), LocalizedText::empty(), id: 1),
        ]));

        self::assertSame(['items.0.kind'], $paths);
    }

    public function testATargetIsSelfOrBlank(): void
    {
        self::assertSame(['items.0.target'], $this->problems(fn () => $this->planner()->plan([], [
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'L']), LocalizedText::empty(), target: '_top'),
        ])));
        self::assertSame('_blank', $this->planner()->plan([], [
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'L']), LocalizedText::empty(), target: '_blank'),
        ])->items[0]->target);
    }

    public function testKeysAndRemoteIdsOfNewItemsAreUnique(): void
    {
        $current = [$this->item(1)];
        $draft = [
            $this->link('A', key: 'k'),
            $this->link('B', key: 'k'),
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'C']), LocalizedText::empty(), remoteId: 'remote-1'),
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'D']), LocalizedText::empty(), remoteId: 'same'),
            new ItemDraft(ItemKind::Link, LocalizedText::of(['eng-GB' => 'E']), LocalizedText::empty(), remoteId: 'same'),
        ];

        self::assertSame(['items.1.key', 'items.2.remoteId', 'items.4.remoteId'], $this->problems(fn () => $this->planner()->plan($current, [...$draft, $this->link(id: 1)])));
    }

    public function testEveryProblemIsReportedNotOnlyTheFirst(): void
    {
        $paths = $this->problems(fn () => $this->planner()->plan([], [
            $this->link(url: 'javascript:1'),
            new ItemDraft(ItemKind::Container, LocalizedText::empty(), LocalizedText::empty(), children: [$this->link(url: 'data:x')]),
        ]));

        self::assertSame(['items.0.url.eng-GB', 'items.1.name', 'items.1.children.0.url.eng-GB'], $paths);
    }

    public function testVersionChangesWithAnyField(): void
    {
        $menu = new Menu(1, 'r', 'Main', 'main', 62);
        $items = [$this->item(1, children: [$this->item(2)]), $this->item(3, ItemKind::Content, '', [], 7)];
        $version = TreeVersion::of($menu, $items);

        self::assertSame($version, TreeVersion::of($menu, $items));
        self::assertMatchesRegularExpression('/^[0-9a-f]{40}$/', $version);

        $changes = [
            'menu name' => TreeVersion::of(new Menu(1, 'r', 'Other', 'main', 62), $items),
            'menu type' => TreeVersion::of(new Menu(1, 'r', 'Main', 'menu_footer', 62), $items),
            'menu root' => TreeVersion::of(new Menu(1, 'r', 'Main', 'main', 63), $items),
            'menu scope' => TreeVersion::of(new Menu(1, 'r', 'Main', 'main', 62, 0, 'site_group'), $items),
            'an item name' => TreeVersion::of($menu, [$this->item(1, name: 'X', children: [$this->item(2)]), $items[1]]),
            'a child' => TreeVersion::of($menu, [$this->item(1), $items[1]]),
            'the order' => TreeVersion::of($menu, [$items[1], $items[0]]),
            'a content' => TreeVersion::of($menu, [$items[0], $this->item(3, ItemKind::Content, '', [], 8)]),
            'a url' => TreeVersion::of($menu, [$this->item(1, url: '/y', children: [$this->item(2)]), $items[1]]),
            'a target' => TreeVersion::of($menu, [new Item(1, 'remote-1', ItemKind::Link, LocalizedText::of(['eng-GB' => 'Item']), LocalizedText::of(['eng-GB' => '/']), '_blank', true, null, [$this->item(2)]), $items[1]]),
            'active' => TreeVersion::of($menu, [new Item(1, 'remote-1', ItemKind::Link, LocalizedText::of(['eng-GB' => 'Item']), LocalizedText::of(['eng-GB' => '/']), null, false, null, [$this->item(2)]), $items[1]]),
        ];
        foreach ($changes as $what => $changed) {
            self::assertNotSame($version, $changed, 'The version did not change with: '.$what);
        }
    }

    public function testTheOrderOfTheLanguagesOfATextIsNotAChange(): void
    {
        $menu = new Menu(1, 'r', 'Main', 'main', 62);
        $a = new Item(1, 'r1', ItemKind::Link, LocalizedText::of(['eng-GB' => 'A', 'fre-FR' => 'B']), LocalizedText::empty(), null, true, null);
        $b = new Item(1, 'r1', ItemKind::Link, LocalizedText::of(['fre-FR' => 'B', 'eng-GB' => 'A']), LocalizedText::empty(), null, true, null);

        self::assertSame(TreeVersion::of($menu, [$a]), TreeVersion::of($menu, [$b]));
    }
}
