<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\HttpCache;

use FOS\HttpCache\ResponseTagger;
use Masilia\Contracts\IbexaMenus\MenuResolver;
use Masilia\Contracts\IbexaMenus\Value\ResolvedMenu;
use Masilia\IbexaMenus\Cache\MenuCacheTags;

/**
 * Tags the response of the page that shows a menu with the menu, whether the menu comes from the cache or not: that is how the page is
 * found and purged when the menu changes. A site that has no menu is tagged too (the tag of all menus), for the day it gets one; so is a site that has one, for the day a more specific one is made.
 *
 * @internal
 */
final readonly class TaggingMenuResolver implements MenuResolver
{
    public function __construct(
        private MenuResolver $inner,
        private ResponseTagger $tagger,
    ) {
    }

    public function resolve(string $type, int $rootLocationId): ?ResolvedMenu
    {
        return $this->tagged($this->inner->resolve($type, $rootLocationId));
    }

    public function resolveCurrent(string $type): ?ResolvedMenu
    {
        return $this->tagged($this->inner->resolveCurrent($type));
    }

    private function tagged(?ResolvedMenu $menu): ?ResolvedMenu
    {
        // The tag of all the menus too, whatever the menu: a menu made for a siteaccess takes the place of the one of its site, and the
        // pages that showed the menu of the site have to go when it is made.
        $this->tagger->addTags($menu === null ? [MenuCacheTags::ALL_MENUS] : [MenuCacheTags::menu($menu->menuId), MenuCacheTags::ALL_MENUS]);

        return $menu;
    }
}
