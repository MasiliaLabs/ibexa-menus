<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Placement;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\Placement;

/**
 * What the placements of a content (the value of its field `menuitem`) change in the tree of one menu. Pure: the tree and the placements go
 * in, the new tree comes out (or null when nothing changes, so that a publish that changes nothing writes nothing).
 *
 * The rules:
 *  - a placement with an id points to an item of this content in this menu; one that points to nothing, or to the item of another content,
 *    is dropped (the item was deleted elsewhere, or the value is wrong);
 *  - such an item changes its parent and its place only when the placement says `moved`: a publish does not undo the order that the editors
 *    gave the menu;
 *  - a placement without an id puts the content in the menu, under its parent, at its place; the same value published again finds the item
 *    there and adds nothing;
 *  - an item is removed only when the previous version of the content had it in its placements (by its id, or, with no id yet, by its
 *    parent) and the new one does not (the editor took it off): items that the menu editor added since are never touched by a publish that did not show them. With no previous version,
 *    nothing is removed;
 *  - what is under a removed item goes up to its parent, in its place.
 *
 * @internal
 */
final class PlacementPlanner
{
    /**
     * @param list<Item>           $items    the tree of the menu
     * @param list<Placement>      $desired  the placements of the new version that are in this menu
     * @param list<Placement>|null $previous the placements of the previous version that are in this menu; null when there is no previous version
     *
     * @return list<ItemDraft>|null the new tree, or null when it does not change
     */
    public function plan(int $contentId, array $items, array $desired, ?array $previous): ?array
    {
        $roots = array_map(PlacementNode::fromItem(...), $items);
        $before = $this->shape($roots);

        $own = [];
        $this->collect($roots, null, $contentId, $own);

        // Which of the items of this content the value keeps: by id, or (no id) by the parent it asks for.
        $kept = [];
        $toApply = [];
        foreach ($desired as $placement) {
            if ($placement->id !== null) {
                // An item at the first level has no parent: the value is null, so isset() would say it is not there.
                if (\array_key_exists($placement->id, $own)) {
                    $kept[$placement->id] = true;
                    $toApply[] = $placement;
                }
                continue;
            }
            $satisfied = false;
            foreach ($own as $id => $parentId) {
                if ($parentId === $placement->parentId) {
                    $kept[$id] = true;
                    $satisfied = true;
                }
            }
            if (!$satisfied) {
                $toApply[] = $placement;
            }
        }

        if ($previous !== null) {
            // The previous value had an item by its id, or (the value of the first publish has no id yet: the item did not exist) by the
            // parent that it asked for, which is where the item still is unless the menu editor moved it since.
            $had = [];
            $hadUnder = [];
            foreach ($previous as $placement) {
                if ($placement->id !== null) {
                    $had[$placement->id] = true;
                } else {
                    $hadUnder[$placement->parentId ?? 0] = true;
                }
            }
            $removed = [];
            foreach ($own as $id => $parentId) {
                if ((isset($had[$id]) || isset($hadUnder[$parentId ?? 0])) && !isset($kept[$id])) {
                    $removed[] = $id;
                }
            }
            $this->remove($roots, $removed);
        }

        $created = [];
        foreach ($toApply as $placement) {
            if ($placement->id !== null) {
                if ($placement->moved) {
                    $this->move($roots, $placement->id, $placement->parentId, $placement->position);
                }
                continue;
            }
            // Twice the same parent in one value is one item (the type refuses it, but the value may come from elsewhere).
            if (isset($created[$placement->parentId ?? 0])) {
                continue;
            }
            $created[$placement->parentId ?? 0] = true;
            $this->insert($roots, PlacementNode::forContent($contentId, 'placement-'.\count($created)), $placement->parentId, $placement->position);
        }

        return $this->shape($roots) === $before ? null : $this->drafts($roots);
    }

    /**
     * The tree without any item of a content (it was deleted): what is under them goes up.
     *
     * @param list<Item> $items
     *
     * @return list<ItemDraft>|null null when the content is not in the menu
     */
    public function withoutContent(int $contentId, array $items): ?array
    {
        $roots = array_map(PlacementNode::fromItem(...), $items);
        $own = [];
        $this->collect($roots, null, $contentId, $own);
        if ($own === []) {
            return null;
        }

        $this->remove($roots, array_keys($own));

        return $this->drafts($roots);
    }

    /**
     * @param list<PlacementNode> $nodes
     *
     * @return list<ItemDraft>
     */
    private function drafts(array $nodes): array
    {
        return array_map(static fn (PlacementNode $node): ItemDraft => $node->toDraft(), $nodes);
    }

    /** @param list<PlacementNode> $nodes */
    private function shape(array $nodes): string
    {
        return implode(',', array_map(static fn (PlacementNode $node): string => $node->shape(), $nodes));
    }

    /**
     * The items of the content, by id, with the id of their parent.
     *
     * @param list<PlacementNode>  $nodes
     * @param array<int, int|null> $own
     */
    private function collect(array $nodes, ?int $parentId, int $contentId, array &$own): void
    {
        foreach ($nodes as $node) {
            if ($node->id !== null && $node->contentId === $contentId) {
                $own[$node->id] = $parentId;
            }
            $this->collect($node->children, $node->id, $contentId, $own);
        }
    }

    /**
     * @param list<PlacementNode> $nodes
     * @param list<int>           $ids
     */
    private function remove(array &$nodes, array $ids): void
    {
        $result = [];
        foreach ($nodes as $node) {
            $this->remove($node->children, $ids);
            if ($node->id !== null && \in_array($node->id, $ids, true)) {
                array_push($result, ...$node->children);
                continue;
            }
            $result[] = $node;
        }
        $nodes = $result;
    }

    /**
     * Moves an item under a parent at a place, unless that would put it under itself or under a parent that is not in the menu: then it
     * stays where it is.
     *
     * @param list<PlacementNode> $roots
     */
    private function move(array &$roots, int $id, ?int $parentId, int $position): void
    {
        $node = $this->find($roots, $id);
        if ($node === null) {
            return;
        }
        if ($parentId !== null && ($parentId === $id || $this->find($node->children, $parentId) !== null || $this->find($roots, $parentId) === null)) {
            return;
        }

        $this->detach($roots, $id);
        $this->insert($roots, $node, $parentId, $position);
    }

    /**
     * @param list<PlacementNode> $roots
     */
    private function insert(array &$roots, PlacementNode $node, ?int $parentId, int $position): void
    {
        $parent = $parentId === null ? null : $this->find($roots, $parentId);
        if ($parent === null) {
            $roots = $this->spliced($roots, $node, $position);

            return;
        }
        $parent->children = $this->spliced($parent->children, $node, $position);
    }

    /**
     * @param list<PlacementNode> $nodes
     *
     * @return list<PlacementNode>
     */
    private function spliced(array $nodes, PlacementNode $node, int $position): array
    {
        $at = max(0, min($position, \count($nodes)));

        return [...\array_slice($nodes, 0, $at), $node, ...\array_slice($nodes, $at)];
    }

    /** @param list<PlacementNode> $nodes */
    private function detach(array &$nodes, int $id): void
    {
        $result = [];
        foreach ($nodes as $node) {
            if ($node->id === $id) {
                continue;
            }
            $this->detach($node->children, $id);
            $result[] = $node;
        }
        $nodes = $result;
    }

    /** @param list<PlacementNode> $nodes */
    private function find(array $nodes, int $id): ?PlacementNode
    {
        foreach ($nodes as $node) {
            if ($node->id === $id) {
                return $node;
            }
            $inside = $this->find($node->children, $id);
            if ($inside !== null) {
                return $inside;
            }
        }

        return null;
    }
}
