<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Placement;

use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\IbexaMenus\HttpCache\AffectedMenus;

/**
 * The menus that a content is in now, as the menus have it (the field of the content only has what was last saved with it).
 *
 * @internal
 */
final readonly class ContentPlacements
{
    public function __construct(
        private MenuService $menus,
        private AffectedMenus $affected,
        private ItemLabels $labels,
    ) {
    }

    /**
     * @param list<string> $languages by priority, for the labels
     *
     * @return list<ContentPlacement> by menu name
     */
    public function of(int $contentId, array $languages): array
    {
        $trees = [];
        foreach ($this->affected->byContent([$contentId]) as $menuId) {
            try {
                $trees[] = $this->menus->loadTree($menuId);
            } catch (MenuNotFound) {
                // Deleted since the items were counted: there is nothing of it to show.
            }
        }

        $items = [];
        foreach ($trees as $tree) {
            array_push($items, ...$tree->items);
        }
        $labels = $this->labels->of($items, $languages);

        $found = [];
        foreach ($trees as $tree) {
            $this->collect($tree->items, null, [], $contentId, $tree->menu->id, $tree->menu->name, $labels, $found);
        }
        usort($found, static fn (ContentPlacement $a, ContentPlacement $b): int => [$a->menuName, $a->menuId, $a->itemId] <=> [$b->menuName, $b->menuId, $b->itemId]);

        return $found;
    }

    /**
     * @param list<Item>             $items
     * @param list<string>           $trail
     * @param array<int, string>     $labels
     * @param list<ContentPlacement> $found
     */
    private function collect(array $items, ?int $parentId, array $trail, int $contentId, int $menuId, string $menuName, array $labels, array &$found): void
    {
        foreach ($items as $position => $item) {
            if ($item->contentId === $contentId) {
                $found[] = new ContentPlacement($menuId, $menuName, $item->id, $parentId, $position, $trail);
            }
            $this->collect($item->children, $item->id, [...$trail, $labels[$item->id] ?? '#'.$item->id], $contentId, $menuId, $menuName, $labels, $found);
        }
    }
}
