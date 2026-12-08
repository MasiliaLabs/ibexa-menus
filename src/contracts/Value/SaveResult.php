<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** What a save leaves: the tree as it is now, and the ids that the new items got. */
final readonly class SaveResult
{
    /** @param array<string, int> $idMap the `key` of each new item of the draft => its id */
    public function __construct(
        public MenuTree $tree,
        public array $idMap,
    ) {
    }
}
