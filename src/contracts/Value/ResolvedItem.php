<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** An item of a menu as the front shows it: the content resolved, the language chosen, what the visitor may not see left out. */
final readonly class ResolvedItem
{
    /**
     * @param string               $name     what a template calls the item: the label of a link or of a group, "location-<id>" for a content
     * @param string               $label    what is shown
     * @param ?string              $uri      where it leads; null: nowhere (a group, or an item that is switched off)
     * @param array<string, mixed> $extras   contentId, locationId, locationRemoteId of a content; itemId, remoteId and kind of every item
     * @param list<ResolvedItem>   $children
     */
    public function __construct(
        public int $id,
        public ItemKind $kind,
        public string $name,
        public string $label,
        public ?string $uri,
        public ?string $target,
        public array $extras,
        public array $children = [],
    ) {
    }
}
