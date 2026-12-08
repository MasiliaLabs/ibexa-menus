<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Placement;

/**
 * Where a content is in a menu now: the item, its parent and its place among its siblings, and the names above it.
 *
 * @internal
 */
final readonly class ContentPlacement
{
    /** @param list<string> $trail the labels of the items above it, from the first level down */
    public function __construct(
        public int $menuId,
        public string $menuName,
        public int $itemId,
        public ?int $parentId,
        public int $position,
        public array $trail,
    ) {
    }
}
