<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** Where a content sits in a menu, as the editor of the content says it (the value of the field type). */
final readonly class Placement
{
    /**
     * @param ?int $id       the item of the content in the menu; null: it is not in the menu yet
     * @param ?int $parentId the item it sits under; null: at the first level
     * @param bool $moved    the editor chose the parent or the position: otherwise an existing item stays where an administrator put it
     */
    public function __construct(
        public ?int $id,
        public int $menuId,
        public ?int $parentId,
        public int $position,
        public bool $moved = false,
    ) {
    }
}
