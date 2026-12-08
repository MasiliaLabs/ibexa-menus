<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** A menu with its items. */
final readonly class MenuTree
{
    /**
     * @param string     $version what the tree is when it was read: a save that says another version is refused (somebody changed it)
     * @param list<Item> $items   the first level
     */
    public function __construct(
        public Menu $menu,
        public string $version,
        public array $items,
    ) {
    }
}
