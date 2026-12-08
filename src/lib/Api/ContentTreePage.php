<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Api;

/**
 * A location and a page of its children. `total` counts the children Ibexa lists (those the user may read), the ones of a content type
 * that cannot go in a menu included: the page asked for is a window on that list, so the next one starts at `offset + scanned`.
 *
 * @internal
 */
final readonly class ContentTreePage
{
    /** @param list<ContentTreeNode> $children */
    public function __construct(
        public ContentTreeNode $location,
        public array $children,
        public int $total,
        public int $offset,
        public int $scanned,
    ) {
    }

    public function hasMore(): bool
    {
        return $this->offset + $this->scanned < $this->total;
    }
}
