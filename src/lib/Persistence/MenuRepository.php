<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence;

use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;

/**
 * Where the menus are kept: the one thing the service needs from a database, so that its rules are tested without one.
 *
 * @internal
 */
interface MenuRepository
{
    /** @return list<Menu> by name */
    public function menus(): array;

    /** @return array<int, int> the number of items of each menu, by menu id (a menu without item is not in it) */
    public function itemCounts(): array;

    public function menu(int $id): ?Menu;

    public function menuByRemoteId(string $remoteId): ?Menu;

    public function menuByTypeAndRoot(string $type, int $rootLocationId): ?Menu;

    /** @return list<MenuItem> every item of the menu, by position then id (the parents are not necessarily before their children) */
    public function items(Menu $menu): array;

    /** Whether an item of any menu has this remote id (it is unique in the table). */
    public function itemRemoteIdTaken(string $remoteId): bool;

    public function add(Menu|MenuItem $entity): void;

    public function remove(Menu|MenuItem $entity): void;

    /** Writes what was added, changed and removed. */
    public function flush(): void;

    /**
     * Runs the work all or nothing.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;
}
