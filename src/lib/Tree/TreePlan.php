<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tree;

/**
 * What it takes to make the tree of a menu what a draft says: the items to write (kept and new, level by level) and the items that
 * are no more.
 *
 * @internal
 */
final readonly class TreePlan
{
    /**
     * @param list<PlannedItem> $items      the first level
     * @param list<int>         $removedIds every item that was in the menu and is not in the draft, at any depth
     */
    public function __construct(
        public array $items,
        public array $removedIds,
    ) {
    }
}
