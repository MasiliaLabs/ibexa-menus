<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tree;

use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;

/**
 * An item of the tree that is to be written, checked: the texts can be stored, the position is its place among its siblings.
 *
 * @internal
 */
final readonly class PlannedItem
{
    /**
     * @param ?int              $id       the item that is kept; null: a new one
     * @param list<PlannedItem> $children
     */
    public function __construct(
        public ?int $id,
        public ?string $key,
        public ?string $remoteId,
        public ItemKind $kind,
        public LocalizedText $name,
        public LocalizedText $url,
        public ?string $target,
        public bool $active,
        public ?int $contentId,
        public int $position,
        public array $children = [],
    ) {
    }
}
