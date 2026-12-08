<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Placement;

use Masilia\Contracts\IbexaMenus\Value\Item;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\ItemKind;
use Masilia\Contracts\IbexaMenus\Value\LocalizedText;

/**
 * An item of the menu while the planner changes the tree: what the item is, and the nodes below it. The planner moves nodes from one list
 * to another; the tree goes back to drafts at the end.
 *
 * @internal
 */
final class PlacementNode
{
    /** @param list<self> $children */
    private function __construct(
        public readonly ?int $id,
        public readonly ?string $key,
        public readonly ItemKind $kind,
        public readonly LocalizedText $name,
        public readonly LocalizedText $url,
        public readonly ?string $target,
        public readonly bool $active,
        public readonly ?int $contentId,
        public array $children = [],
    ) {
    }

    public static function fromItem(Item $item): self
    {
        return new self(
            $item->id,
            null,
            $item->kind,
            $item->name,
            $item->url,
            $item->target,
            $item->active,
            $item->contentId,
            array_map(self::fromItem(...), $item->children),
        );
    }

    /** A page that the editor put in the menu: it has the name of its content, and no text of its own. */
    public static function forContent(int $contentId, string $key): self
    {
        return new self(null, $key, ItemKind::Content, LocalizedText::empty(), LocalizedText::empty(), null, true, $contentId);
    }

    public function toDraft(): ItemDraft
    {
        return new ItemDraft(
            $this->kind,
            $this->name,
            $this->url,
            $this->target,
            $this->active,
            $this->contentId,
            $this->id,
            $this->key,
            null,
            array_map(static fn (self $child): ItemDraft => $child->toDraft(), $this->children),
        );
    }

    /** The shape of the tree, as text: two trees with the same shape need no save. */
    public function shape(): string
    {
        return ($this->id ?? $this->key ?? '?').'('.implode(',', array_map(static fn (self $child): string => $child->shape(), $this->children)).')';
    }
}
