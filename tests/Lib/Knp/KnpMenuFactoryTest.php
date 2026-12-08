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
}
