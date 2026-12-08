<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** An item of a menu, as it is stored, with its children. */
final readonly class Item
{
    /**
     * @param LocalizedText $name      the label; for a content item it only overrides the name of the content (empty: the content's name)
     * @param LocalizedText $url       the address of a link
     * @param ?int          $contentId the content a content item points to
     * @param list<Item>    $children
     */
    public function __construct(
        public int $id,
        public string $remoteId,
        public ItemKind $kind,
        public LocalizedText $name,
        public LocalizedText $url,
        public ?string $target,
        public bool $active,
        public ?int $contentId,
        public array $children = [],
    ) {
    }
}
