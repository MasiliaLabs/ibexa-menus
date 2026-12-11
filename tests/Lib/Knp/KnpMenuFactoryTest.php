<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Lib\Knp;

use InvalidArgumentException;
use Knp\Menu\ItemInterface;
use Knp\Menu\MenuFactory;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\ResolvedItem;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Knp\KnpMenuFactory;
use PHPUnit\Framework\TestCase;

final class KnpMenuFactoryTest extends TestCase
{
    /** @param list<ResolvedItem> $items */
    private function build(array $items): ItemInterface
    {
        return (new KnpMenuFactory(new MenuFactory()))->create(new ResolvedMenu(7, 'Main menu', $items));
    }

    public function testTheTreeHasTheShapeTheThemesRead(): void
    {
        $root = $this->build([
            new ResolvedItem(1, ItemKind::Container, 'Resources', 'Resources', null, null, ['itemId' => 1, 'kind' => 'containermenuitem'], [
                new ResolvedItem(2, ItemKind::Content, 'location-105', 'Five', 'https://x/5', null, ['contentId' => 5, 'locationId' => 105, 'locationRemoteId' => 'r5', 'locationPath' => '/1/2/105/']),
            ]),
            new ResolvedItem(3, ItemKind::Link, 'Docs', 'Docs', 'https://docs.test', '_blank', []),
        ]);

        self::assertSame('Main menu', $root->getName());
        self::assertCount(2, $root->getChildren());
        self::assertTrue($root->hasChildren());
        $group = array_values($root->getChildren())[0];
        self::assertSame('Resources', $group->getName());
        self::assertSame('Resources', $group->getLabel());
        self::assertNull($group->getUri());
        self::assertTrue($group->hasChildren());

        $content = array_values($group->getChildren())[0];
        self::assertSame('location-105', $content->getName());
        self::assertSame('Five', $content->getLabel());
        self::assertSame('https://x/5', $content->getUri());
        self::assertFalse($content->hasChildren());
        self::assertSame(5, $content->getExtra('contentId'));
        self::assertSame(105, $content->getExtra('locationId'));
        self::assertSame('r5', $content->getExtra('locationRemoteId'));
        self::assertNull($content->getExtra('locationPath'), 'What only the cache needs is not given to the templates.');
        self::assertSame($group, $content->getParent());
    }

    public function testItemsThatAreCalledTheSameAreAllKept(): void
    {
        $root = $this->build([
            new ResolvedItem(1, ItemKind::Link, 'Contact', 'Contact', '/a', null, []),
            new ResolvedItem(2, ItemKind::Link, 'Contact', 'Contact', '/b', null, []),
            new ResolvedItem(3, ItemKind::Content, 'location-9', 'News', 'https://x/9', null, ['contentId' => 9, 'locationId' => 9]),
            new ResolvedItem(4, ItemKind::Content, 'location-9', 'News', 'https://x/9', null, ['contentId' => 9, 'locationId' => 9]),
        ]);

        $children = array_values($root->getChildren());
        self::assertCount(4, $children);
        self::assertSame(['/a', '/b', 'https://x/9', 'https://x/9'], array_map(static fn (ItemInterface $item): ?string => $item->getUri(), $children));
        self::assertSame(['item-1', 'item-2', 'item-3', 'item-4'], array_keys($root->getChildren()));
    }

    public function testTheTargetIsAnAttributeOfTheLink(): void
    {
        $root = $this->build([
            new ResolvedItem(1, ItemKind::Link, 'Docs', 'Docs', 'https://docs.test', '_blank', []),
            new ResolvedItem(2, ItemKind::Link, 'Home', 'Home', '/', null, []),
        ]);
        [$docs, $home] = array_values($root->getChildren());

        self::assertSame('_blank', $docs->getLinkAttribute('target'));
        self::assertNull($home->getLinkAttribute('target'));
        self::assertSame([], $home->getLinkAttributes());
    }

    public function testAnEmptyMenuIsARootWithoutChildren(): void
    {
        $root = $this->build([]);

        self::assertFalse($root->hasChildren());
        self::assertSame(7, $root->getExtra('menuId'));
    }

    public function testTheOrderIsTheOrderOfTheMenu(): void
    {
        $root = $this->build([
            new ResolvedItem(9, ItemKind::Link, 'Z', 'Z', '/z', null, []),
            new ResolvedItem(1, ItemKind::Link, 'A', 'A', '/a', null, []),
        ]);

        self::assertSame(['Z', 'A'], array_map(static fn (ItemInterface $item): string => $item->getLabel(), array_values($root->getChildren())));
    }

    public function testAnItemAlreadyInAMenuCannotBeAddedToAnother(): void
    {
        $root = $this->build([new ResolvedItem(1, ItemKind::Link, 'A', 'A', '/a', null, [])]);
        $other = $this->build([]);

        $this->expectException(InvalidArgumentException::class);
        $other->addChild(array_values($root->getChildren())[0]);
    }

    /** @return list<ResolvedItem> About (page 20, location 105) > Team (page 21, location 106); Blog (location 300); Docs (a link) */
    private function site(): array
    {
        return [
            new ResolvedItem(1, ItemKind::Content, 'location-105', 'About', 'https://x/about', null, ['locationId' => 105], [
                new ResolvedItem(2, ItemKind::Content, 'location-106', 'Team', 'https://x/team', null, ['locationId' => 106]),
            ]),
            new ResolvedItem(3, ItemKind::Container, 'Group', 'Group', null, null, [], [
                new ResolvedItem(4, ItemKind::Content, 'location-300', 'Blog', 'https://x/blog', null, ['locationId' => 300]),
            ]),
            new ResolvedItem(5, ItemKind::Link, 'Docs', 'Docs', '/docs', null, []),
        ];
    }

    /**
     * @param list<int> $path
     *
     * @return array<string, array{current: bool, trail: bool}> by the name of the item
     */
    private function marks(array $path): array
    {
        $root = (new KnpMenuFactory(new MenuFactory()))->create(new ResolvedMenu(7, 'Main menu', $this->site()), $path);
        $marks = [];
        $walk = static function (ItemInterface $item) use (&$walk, &$marks): void {
            foreach ($item->getChildren() as $child) {
                $marks[$child->getLabel()] = ['current' => $child->isCurrent() === true, 'trail' => $child->getExtra('inTrail') === true];
                $walk($child);
            }
        };
        $walk($root);

        return $marks;
    }

    public function testWithoutAPageNothingIsMarked(): void
    {
        foreach ($this->marks([]) as $mark) {
            self::assertSame(['current' => false, 'trail' => false], $mark);
        }
    }

    public function testThePageThatIsShownIsCurrentAndTheItemsAboveItAreInTheTrail(): void
    {
        $marks = $this->marks([1, 2, 105, 106]);

        self::assertSame(['current' => true, 'trail' => true], $marks['Team']);
        self::assertSame(['current' => false, 'trail' => true], $marks['About'], 'the parent in the menu, and the page above in the content');
        self::assertSame(['current' => false, 'trail' => false], $marks['Blog']);
        self::assertSame(['current' => false, 'trail' => false], $marks['Group']);
        self::assertSame(['current' => false, 'trail' => false], $marks['Docs']);
    }

    public function testAPageBelowAnItemOfTheMenuPutsThatItemInTheTrailWithoutAnyItemBeingCurrent(): void
    {
        $marks = $this->marks([1, 2, 105, 999]);

        self::assertSame(['current' => false, 'trail' => true], $marks['About'], 'a page of the section that the menu does not list');
        self::assertSame(['current' => false, 'trail' => false], $marks['Team']);
    }

    public function testTheGroupThatHoldsTheCurrentItemIsInTheTrail(): void
    {
        $marks = $this->marks([1, 300]);

        self::assertSame(['current' => true, 'trail' => true], $marks['Blog']);
        self::assertSame(['current' => false, 'trail' => true], $marks['Group'], 'a group has no page: it is in the trail for what it holds');
        self::assertSame(['current' => false, 'trail' => false], $marks['About']);
    }

    public function testAPageThatIsTwiceInTheMenuIsCurrentOnce(): void
    {
        $root = (new KnpMenuFactory(new MenuFactory()))->create(new ResolvedMenu(7, 'Main', [
            new ResolvedItem(1, ItemKind::Content, 'a', 'First', 'https://x/9', null, ['locationId' => 9]),
            new ResolvedItem(2, ItemKind::Content, 'b', 'Second', 'https://x/9', null, ['locationId' => 9]),
        ]), [1, 9]);

        $current = array_values(array_filter($root->getChildren(), static fn (ItemInterface $item): bool => $item->isCurrent() === true));
        self::assertCount(1, $current);
        self::assertSame('First', $current[0]->getLabel());
    }
}
