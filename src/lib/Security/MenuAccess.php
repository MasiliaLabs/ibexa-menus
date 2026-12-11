<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Security;

use Masilia\Contracts\IbexaMenus\Value\Menu;

/**
 * What the current user may do with a menu. The policies `masilia_menu/view`, `manage` and `place` can carry Ibexa's SiteAccess
 * limitation: a user then reaches the menus of the sites (siteaccesses) the limitation names, and no others.
 *
 *  - a menu for **one siteaccess** needs that siteaccess;
 *  - a menu for **a site** needs one of the siteaccesses of the site (the site is the group of its languages);
 *  - a menu for **every site** needs every front siteaccess (a user who has one site only does not change what all the sites show);
 *  - a menu of before the scopes is checked through the siteaccesses that have its root.
 *
 * `manage` includes `place`: whoever may change a menu may put a page in it.
 *
 * @internal
 */
interface MenuAccess
{
    public function canView(Menu $menu): bool;

    public function canManage(Menu $menu): bool;

    /** Whether a page may be put in (or taken out of) the menu from the form of the page. */
    public function canPlace(Menu $menu): bool;

    /** Whether a menu may be made for this scope (null: every site). */
    public function canCreate(?string $scope): bool;

    /** Whether the user may see at least some menus (what the page of the menus needs to open). */
    public function mayView(): bool;

    /** Whether the user may change at least some menus, or make some. */
    public function mayManage(): bool;
}
