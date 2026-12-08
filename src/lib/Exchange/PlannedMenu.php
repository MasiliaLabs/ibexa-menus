<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Exchange;

use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;

/**
 * A menu of the file, read and checked, ready to be written.
 *
 * @internal
 */
final readonly class PlannedMenu
{
    /** @param list<ItemDraft> $items what the menu holds after the import (those it has, when the file says nothing of its items) */
    public function __construct(
        public MenuDraft $header,
        public ?Menu $existing,
        public array $items,
        public ?string $version,
        public bool $changed,
    ) {
    }
}
