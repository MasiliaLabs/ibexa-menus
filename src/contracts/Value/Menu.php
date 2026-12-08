<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** A menu: the list of its items is its {@see MenuTree}. */
final readonly class Menu
{
    /**
     * @param ?string $type           the part of the site it is for ("main", "menu_footer"…), one of the types of the configuration
     * @param ?int    $rootLocationId the root of the site it belongs to; null: a menu any site of the repository may use
     */
    public function __construct(
        public int $id,
        public string $remoteId,
        public string $name,
        public ?string $type,
        public ?int $rootLocationId,
        public int $itemCount = 0,
    ) {
    }
}
