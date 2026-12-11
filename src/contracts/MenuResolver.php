<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus;

use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;

/** The menu of a site as the current visitor may see it, in the language of the current siteaccess. */
interface MenuResolver
{
    /**
     * The menu of this type for the site that has this root. When the root is the one of the current siteaccess, it is the menu that
     * {@see resolveCurrent()} gives.
     *
     * @return ?ResolvedMenu null when there is no menu of this type for the site
     */
    public function resolve(string $type, int $rootLocationId): ?ResolvedMenu;

    /**
     * The menu of this type for the current siteaccess, the most specific first: a menu made for this siteaccess, then one made for its site
     * (the siteaccess group), then a menu that only knows the root of the site (the menus of before the scopes), then the menu of every site.
     *
     * @return ?ResolvedMenu null when there is none
     */
    public function resolveCurrent(string $type): ?ResolvedMenu;
}
