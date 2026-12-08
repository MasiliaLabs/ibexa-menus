<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Cache;

/**
 * Tells the caches that a menu is no more what they hold. It is called after the change is committed, never before: a cache refilled
 * between the two would keep the old menu.
 *
 * @internal
 */
interface MenuCacheInvalidator
{
    /** The tree or the header of one menu changed. */
    public function menuChanged(int $menuId): void;

    /** A menu was created or deleted, or changed the type or the site it is for: any lookup "the menu of this type for this site" is stale. */
    public function menusChanged(): void;
}
