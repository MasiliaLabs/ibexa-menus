<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/**
 * An item of the tree that is saved: the position is its place among its siblings, and the order of the children is theirs.
 *
 * An item that exists has its `id`; a new one has none, and a `key` (any text, unique in the tree) so that the answer can say which id it
 * got.
 */
final readonly class ItemDraft
{
    /**
     * @param ?int            $id       the item that is kept (and changed); null: a new item
     * @param ?string         $key      what the caller calls a new item
     * @param ?string         $remoteId a stable identity of a new item, to import under; null: one is made up
     * @param list<ItemDraft> $children
     */
    public function __construct(
        public ItemKind $kind,
        public LocalizedText $name,
        public LocalizedText $url,
        public ?string $target = null,
        public bool $active = true,
        public ?int $contentId = null,
        public ?int $id = null,
        public ?string $key = null,
        public ?string $remoteId = null,
        public array $children = [],
    ) {
    }
}
