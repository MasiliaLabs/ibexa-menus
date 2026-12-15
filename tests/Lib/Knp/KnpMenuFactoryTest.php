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
        self::assertSame(['current' => false, 'trail' => true], $marks['About'], 'the parent in the menu');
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

    public function testTheTrailIsTheBranchOfTheMenuNotThePagesAboveOnTheSite(): void
    {
        // Home is the root page of the site, so it is above every page, but in the menu it is a leaf next to About.
        $home = new ResolvedItem(9, ItemKind::Content, 'location-2', 'Home', 'https://x/', null, ['locationId' => 2]);
        $root = (new KnpMenuFactory(new MenuFactory()))->create(new ResolvedMenu(7, 'Main menu', [$home, ...$this->site()]), [1, 2, 105, 106]);

        self::assertNotTrue($root['item-9']->getExtra('inTrail'), 'a leaf that is not the page is never in the trail');
        self::assertTrue($root['item-1']->getExtra('inTrail'));
        self::assertTrue($root['item-1']['item-2']->isCurrent());
    }

    public function testAPageOutsideTheMenuIsNotHeldByAnItemWithoutChildren(): void
    {
        $home = new ResolvedItem(9, ItemKind::Content, 'location-2', 'Home', 'https://x/', null, ['locationId' => 2]);
        $root = (new KnpMenuFactory(new MenuFactory()))->create(new ResolvedMenu(7, 'Main menu', [$home, ...$this->site()]), [1, 2, 999]);

        foreach ($root->getChildren() as $item) {
            self::assertNotTrue($item->getExtra('inTrail'), $item->getLabel());
        }
    }

    public function testAPageOutsideTheMenuUsesTheNearestPageAboveThatIsInIt(): void
    {
        $marks = $this->marks([1, 2, 105, 106, 999]);

        self::assertSame(['current' => false, 'trail' => true], $marks['About'], 'Team is a leaf: the nearest item with children holds the page');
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

    /**
     * Home (a link, "/"), About (a page, location 105, with Team below), a link to "/docs", a group with a link to "/docs/api/" below it, and a
     * link to another site that also ends in "/docs".
     *
     * @return list<ResolvedItem>
     */
    private function links(): array
    {
        $link = static fn (int $id, string $label, string $uri, array $children = []): ResolvedItem => new ResolvedItem($id, ItemKind::Link, $label, $label, $uri, null, ['kind' => ItemKind::Link->value], $children);

        return [
            $link(1, 'Home', '/'),
            new ResolvedItem(2, ItemKind::Content, 'location-105', 'About', 'https://x/about', null, ['kind' => ItemKind::Content->value, 'locationId' => 105]),
            $link(3, 'Docs', '/docs'),
            new ResolvedItem(4, ItemKind::Container, 'Group', 'Group', null, null, ['kind' => ItemKind::Container->value], [$link(5, 'Api', '/docs/api/')]),
            $link(6, 'Elsewhere', 'https://other.test/docs/'),
        ];
    }

    /**
     * @param list<int> $path
     *
     * @return array<string, string> "current", "trail" or "" by the label of the item
     */
    private function linkMarks(array $path, ?string $uri): array
    {
        $root = (new KnpMenuFactory(new MenuFactory()))->create(new ResolvedMenu(7, 'Main', $this->links()), $path, $uri);
        $marks = [];
        $walk = static function (ItemInterface $item) use (&$walk, &$marks): void {
            foreach ($item->getChildren() as $child) {
                $marks[$child->getLabel()] = $child->isCurrent() === true ? 'current' : ($child->getExtra('inTrail') === true ? 'trail' : '');
                $walk($child);
            }
        };
        $walk($root);

        return $marks;
    }

    public function testALinkThatIsTheAddressOfThePageIsCurrent(): void
    {
        self::assertSame(['Home' => 'current', 'About' => '', 'Docs' => '', 'Group' => '', 'Api' => '', 'Elsewhere' => ''], $this->linkMarks([], '/'));
        self::assertSame('current', $this->linkMarks([], '/docs')['Docs']);
    }

    public function testTwoWaysOfWritingOneAddressAreOneAddress(): void
    {
        self::assertSame('current', $this->linkMarks([], '/docs/')['Docs'], 'a closing slash is not another page');
        self::assertSame('current', $this->linkMarks([], '/docs?page=2#top')['Docs'], 'neither is a query or a fragment');
        self::assertSame('current', $this->linkMarks([], '/docs/api')['Api'], 'the link says "/docs/api/"');
        self::assertSame('trail', $this->linkMarks([], '/docs/api')['Group'], 'the group of the link is on the way to it');
        self::assertSame('', $this->linkMarks([], '/docs/api')['Docs'], 'a link to a parent path is not the page');
    }

    public function testAnAddressOfAnotherSiteIsNeverThePage(): void
    {
        self::assertSame('', $this->linkMarks([], '/docs/')['Elsewhere'], 'the path is the same, the site is not');
        self::assertSame([], array_filter($this->linkMarks([], 'https://other.test/docs/'), static fn (string $mark): bool => $mark !== ''), 'a page address that is not a local path is given by nobody: no item is marked');
    }

    public function testThePageItemWinsOverALinkToTheSamePage(): void
    {
        $marks = $this->linkMarks([1, 105], '/');

        self::assertSame('current', $marks['About'], 'the page that is shown is the item of the page, by its location');
        self::assertSame('', $marks['Home'], 'the link to "/" is not the current item as well: there is one');
    }

    public function testALinkIsStillFoundWhenThePageCannotBeLocated(): void
    {
        self::assertSame('current', $this->linkMarks([], '/docs')['Docs'], 'no location path (the page could not be read): the address is enough');
        self::assertSame('current', $this->linkMarks([1, 999], '/docs')['Docs'], 'a page that no item has: the address is tried');
    }
}
