<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;

/**
 * The items of a menu, as rows, become the tree that the contracts speak of.
 *
 * @internal
 */
final class ItemTree
{
    /**
     * @param list<MenuItem> $rows every item of the menu, in any order
     *
     * @return list<Item> the first level, each with its children, siblings by position then id
     */
    public static function build(array $rows): array
    {
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[$row->parent()?->id() ?? 0][] = $row;
        }
        foreach ($byParent as &$siblings) {
            usort($siblings, static fn (MenuItem $a, MenuItem $b): int => [$a->position(), $a->id()] <=> [$b->position(), $b->id()]);
        }
        unset($siblings);

        return self::level($byParent, 0);
    }

    /**
     * @param array<int, list<MenuItem>> $byParent
     *
     * @return list<Item>
     */
    private static function level(array $byParent, int $parentId): array
    {
        $items = [];
        foreach ($byParent[$parentId] ?? [] as $row) {
            $id = $row->id();
            if ($id === null) {
                continue;
            }
            $content = $row->kind() === ItemKind::Content;
            $items[] = new Item(
                $id,
                $row->remoteId(),
                $row->kind(),
                $row->name(),
                // The address of a content item is the content ("content:12" is how it is stored, not a text for the editor).
                $content ? LocalizedText::empty() : $row->url(),
                $row->target(),
                $row->isActive(),
                $content ? $row->contentId() : null,
                self::level($byParent, $id),
            );
        }

        return $items;
    }
}
