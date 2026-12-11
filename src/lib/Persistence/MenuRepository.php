<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Persistence;

use DateTimeImmutable;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;
use Masilia\IbexaMenus\Persistence\Entity\MenuRevision;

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

    /** The menu of this type that only knows a root (no scope): the way a menu was attached to a site before the scopes. */
    public function menuByTypeAndRoot(string $type, int $rootLocationId): ?Menu;

    /** The menu of this type for exactly this scope (null: the menus of every site, which have no root either). */
    public function menuByTypeAndScope(string $type, ?string $scope): ?Menu;

    /**
     * The menu, with its row taken for writing until the transaction ends (`SELECT … FOR UPDATE`): whoever saves the menu next waits for this
     * one, and then reads what this one wrote. Without it two saves that read the same version both pass the check, and the second overwrites
     * the first. It is the **first read** of the transaction: a plain read before it would fix the snapshot of the transaction (MariaDB's
     * default isolation) and the rows read after the lock would be those of before the wait. To be called inside {@see transactional()}.
     */
    public function menuForUpdate(int $id): ?Menu;

    /** How many items the menu has, counted by the database (the items are not read for it). */
    public function itemCount(Menu $menu): int;

    /** @return list<MenuItem> every item of the menu, by position then id (the parents are not necessarily before their children) */
    public function items(Menu $menu): array;

    /**
     * The revisions of a menu, newest first, without their trees (what a list shows).
     *
     * @return list<array{id: int, createdAt: DateTimeImmutable, userId: ?int, version: string, summary: string}>
     */
    public function revisionRows(Menu $menu): array;

    /** @return list<int> the ids of the revisions of a menu, newest first */
    public function revisionIds(Menu $menu): array;

    public function revision(int $id): ?MenuRevision;

    /** Writes a revision with the rest of the transaction. */
    public function addRevision(MenuRevision $revision): void;

    /**
     * Removes revisions of a menu at once.
     *
     * @param list<int>|null $ids those to remove; null: all of them
     */
    public function removeRevisions(Menu $menu, ?array $ids): void;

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
