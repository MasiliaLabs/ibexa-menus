<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus\Value;

/** A menu: the list of its items is its {@see MenuTree}. */
final readonly class Menu
{
    /**
     * @param ?string $type           the part of the site it is for ("main", "menu_footer"…), one of the types of the configuration
     * @param ?int    $rootLocationId the root of the tree it shows: derived from the scope of the menu (see `$scope`), and for a menu that has no scope
     *                                the root it was made for; null: a menu any site of the repository may use
     * @param ?string $scope          what the menu is for, as Ibexa names the scopes of its configuration: a site (a siteaccess group), one
     *                                siteaccess, or null for every site (and for the menus of before the scopes, which only know a root)
     */
    public function __construct(
        public int $id,
        public string $remoteId,
        public string $name,
        public ?string $type,
        public ?int $rootLocationId,
        public int $itemCount = 0,
        public ?string $scope = null,
    ) {
    }
}
