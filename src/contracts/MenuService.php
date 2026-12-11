<?php

declare(strict_types=1);

namespace Masilia\Contracts\IbexaMenus;

use Masilia\Contracts\IbexaMenus\Exception\DuplicateMenu;
use Masilia\Contracts\IbexaMenus\Exception\InvalidMenu;
use Masilia\Contracts\IbexaMenus\Exception\MenuNotFound;
use Masilia\Contracts\IbexaMenus\Exception\VersionConflict;
use Masilia\Contracts\IbexaMenus\Value\ItemDraft;
use Masilia\Contracts\IbexaMenus\Value\Menu;
use Masilia\Contracts\IbexaMenus\Value\MenuDraft;
use Masilia\Contracts\IbexaMenus\Value\MenuTree;
use Masilia\Contracts\IbexaMenus\Value\SaveResult;

/**
 * The menus of the repository, and the one way to change them: the admin, the API, the migrations, the commands and the assistant all
 * go through it, so they all obey the same rules.
 */
interface MenuService
{
    /** @return list<Menu> by name */
    public function listMenus(): array;

    /** @throws MenuNotFound */
    public function loadMenu(int $id): Menu;

    /** @throws MenuNotFound */
    public function loadMenuByRemoteId(string $remoteId): Menu;

    /**
     * The menu of this type for the site that has this root, if there is one: the menu of a site (a siteaccess group) whose siteaccesses have
     * this root, else a menu that has no scope and was made for this root.
     */
    public function findMenu(string $type, int $rootLocationId): ?Menu;

    /** The menu of this type for exactly this scope (a site, a siteaccess, or null for every site that has no root of its own), if there is one. */
    public function findMenuForScope(string $type, ?string $scope): ?Menu;

    /**
     * @throws DuplicateMenu when the scope (or the site, for a menu that only has a root) already has a menu of this type
     * @throws InvalidMenu
     */
    public function createMenu(MenuDraft $draft): Menu;

    /** @throws MenuNotFound */
    public function deleteMenu(int $id): void;

    /** @throws MenuNotFound */
    public function loadTree(int $menuId): MenuTree;

    /**
     * Makes the tree of the menu what $items say, and, when $header is given, its name, type and scope (or root) too, all or nothing.
     *
     * @param list<ItemDraft> $items       the whole first level: an item that is not in it is deleted with its children
     * @param string          $baseVersion the version of the tree the caller read
     *
     * @throws MenuNotFound
     * @throws VersionConflict when the tree is not the version the caller read
     * @throws InvalidMenu     when something in the draft is not allowed
     * @throws DuplicateMenu   when $header gives a type that another menu of the site has
     */
    public function saveTree(int $menuId, array $items, string $baseVersion, ?MenuDraft $header = null): SaveResult;
}
