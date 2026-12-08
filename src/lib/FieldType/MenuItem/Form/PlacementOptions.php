<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\FieldType\MenuItem\Form;

use Masilia\Contracts\IbexaMenus\MenuService;
use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\IbexaMenus\HttpCache\AffectedMenus;
use Masilia\IbexaMenus\Placement\ItemLabels;

/**
 * What the field of a menu shows an editor, for a content that is being edited: the menus it may be put in (those of the sites it is under,
 * those of every site, and those it is in already), the items of each, and where the content is in them now. The widget (React) reads it
 * as JSON.
 *
 * @internal
 */
final readonly class PlacementOptions
{
    public function __construct(
        private MenuService $menus,
        private AffectedMenus $affected,
        private ItemLabels $labels,
    ) {
    }

    /** @return array{editable: bool, language: string, label: string, menus: list<array<string, mixed>>, current: list<array<string, int|null>>} */
    public function build(EditContext $context): array
    {
        $trees = [];
        foreach ($this->available($context) as $menu) {
            $trees[] = $this->menus->loadTree($menu->id);
        }

        $items = [];
        foreach ($trees as $tree) {
            array_push($items, ...$tree->items);
        }
        $labels = $this->labels->of($items, [$context->language]);

        $parentContentIds = array_map(static fn (ParentLocation $parent): int => $parent->contentId, $context->parents);

        $menus = [];
        $current = [];
        foreach ($trees as $tree) {
            $menus[] = [
                'id' => $tree->menu->id,
                'name' => $tree->menu->name,
                'items' => $this->nodes($tree->items, $labels),
                // Under the page that holds this one in the site, when the menu has it: where an editor expects a child page to be.
                'defaultParents' => $this->itemsOfContents($tree->items, $parentContentIds),
            ];
            if ($context->contentId !== null) {
                $this->collect($tree, $tree->items, null, $context->contentId, $current);
            }
        }

        return ['editable' => $context->mainLanguage, 'language' => $context->language, 'label' => $context->label, 'menus' => $menus, 'current' => $current];
    }

    /** @return list<Menu> by name */
    private function available(EditContext $context): array
    {
        $roots = [];
        foreach ($context->parents as $parent) {
            array_push($roots, ...$parent->path);
        }
        $roots = array_flip($roots);
        $already = array_flip($context->contentId === null ? [] : $this->affected->byContent([$context->contentId]));

        $found = array_values(array_filter(
            $this->menus->listMenus(),
            static fn (Menu $menu): bool => $menu->rootLocationId === null || isset($roots[$menu->rootLocationId]) || isset($already[$menu->id]),
        ));
        usort($found, static fn (Menu $a, Menu $b): int => [mb_strtolower($a->name), $a->id] <=> [mb_strtolower($b->name), $b->id]);

        return $found;
    }

    /**
     * @param list<Item>         $items
     * @param array<int, string> $labels
     *
     * @return list<array{id: int, label: string, kind: string, children: list<mixed>}>
     */
    private function nodes(array $items, array $labels): array
    {
        return array_map(fn (Item $item): array => [
            'id' => $item->id,
            'label' => $labels[$item->id] ?? '#'.$item->id,
            'kind' => $item->kind === ItemKind::Container ? 'container' : ($item->kind === ItemKind::Content ? 'content' : 'link'),
            'children' => $this->nodes($item->children, $labels),
        ], $items);
    }

    /**
     * @param list<Item> $items
     * @param list<int>  $contentIds
     *
     * @return list<int>
     */
    private function itemsOfContents(array $items, array $contentIds): array
    {
        $ids = [];
        foreach ($items as $item) {
            if ($item->contentId !== null && \in_array($item->contentId, $contentIds, true)) {
                $ids[] = $item->id;
            }
            array_push($ids, ...$this->itemsOfContents($item->children, $contentIds));
        }

        return $ids;
    }

    /**
     * @param list<Item>                    $items
     * @param list<array<string, int|null>> $current
     */
    private function collect(MenuTree $tree, array $items, ?int $parentId, int $contentId, array &$current): void
    {
        foreach ($items as $position => $item) {
            if ($item->contentId === $contentId) {
                $current[] = ['id' => $item->id, 'menuId' => $tree->menu->id, 'parentId' => $parentId, 'position' => $position];
            }
            $this->collect($tree, $item->children, $item->id, $contentId, $current);
        }
    }
}
