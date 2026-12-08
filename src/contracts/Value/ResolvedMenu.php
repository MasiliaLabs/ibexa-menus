<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** A menu as the front shows it. It holds plain values only, so that it can be cached. */
final readonly class ResolvedMenu
{
    /** @param list<ResolvedItem> $items the first level */
    public function __construct(
        public int $menuId,
        public string $name,
        public array $items,
    ) {
    }
}
