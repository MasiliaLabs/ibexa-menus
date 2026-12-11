<?php

declare(strict_types=1);

namespace Masilia\IbexaMenus\Tests\Support;

use LogicException;
use Masilia\IbexaMenus\Persistence\Entity\Menu;
use Masilia\IbexaMenus\Persistence\Entity\MenuItem;
use Masilia\IbexaMenus\Persistence\Entity\MenuRevision;
use Masilia\IbexaMenus\Persistence\MenuRepository;
use ReflectionProperty;

/**
 * The menus in memory. It keeps the rules that the database would: a row gets its id when it is written, and only after the row it points to
 * (the parent, the menu); a row that other rows point to cannot be removed. So a service that writes in the wrong order fails here as it
 * would on MySQL.
 */
final class InMemoryMenuRepository implements MenuRepository
{
    /** @var list<Menu> */
    private array $menus = [];

    /** @var list<MenuItem> */
    private array $items = [];

    /** @var list<MenuRevision> */
    private array $revisions = [];

    /** @var list<Menu|MenuItem> */
    private array $added = [];

    /** @var list<Menu|MenuItem> */
    private array $removed = [];

    private int $nextId = 1;

    /** @var list<string> */
    public array $log = [];

    public int $transactions = 0;

    /** How many times the items of a menu were read whole, and how many times they were only counted. */
    public int $itemsRead = 0;

    public int $itemCounted = 0;

    public function menus(): array
    {
        $menus = $this->menus;
        usort($menus, static fn (Menu $a, Menu $b): int => [$a->name(), $a->id()] <=> [$b->name(), $b->id()]);

        return $menus;
    }

    public function itemCounts(): array
    {
        $counts = [];
        foreach ($this->items as $item) {
            $id = $item->menu()->id();
            $counts[$id] = ($counts[$id] ?? 0) + 1;
        }

        return $counts;
    }

    public function menu(int $id): ?Menu
    {
        foreach ($this->menus as $menu) {
            if ($menu->id() === $id) {
                return $menu;
            }
        }

        return null;
    }

    public function menuForUpdate(int $id): ?Menu
    {
        $this->log[] = 'lock:'.$id;

        return $this->menu($id);
    }

    public function menuByRemoteId(string $remoteId): ?Menu
    {
        foreach ($this->menus as $menu) {
            if ($menu->remoteId() === $remoteId) {
                return $menu;
            }
        }

        return null;
    }

    public function menuByTypeAndRoot(string $type, int $rootLocationId): ?Menu
    {
        foreach ($this->menus as $menu) {
            if ($menu->type() === $type && $menu->rootLocationId() === $rootLocationId && $menu->scope() === null) {
                return $menu;
            }
        }

        return null;
    }

    public function menuByTypeAndScope(string $type, ?string $scope): ?Menu
    {
        foreach ($this->menus as $menu) {
            if ($menu->type() === $type && $menu->scope() === $scope && ($scope !== null || $menu->rootLocationId() === null)) {
                return $menu;
            }
        }

        return null;
    }

    public function itemCount(Menu $menu): int
    {
        ++$this->itemCounted;

        return \count(array_filter($this->items, static fn (MenuItem $item): bool => $item->menu() === $menu));
    }

    public function items(Menu $menu): array
    {
        ++$this->itemsRead;

        return array_values(array_filter($this->items, static fn (MenuItem $item): bool => $item->menu() === $menu));
    }

    public function revisionRows(Menu $menu): array
    {
        $rows = [];
        foreach (array_reverse($this->revisions) as $revision) {
            if ($revision->menu() === $menu) {
                $rows[] = ['id' => (int) $revision->id(), 'createdAt' => $revision->createdAt(), 'userId' => $revision->userId(), 'version' => $revision->version(), 'summary' => $revision->summary()];
            }
        }

        return $rows;
    }

    public function revisionIds(Menu $menu): array
    {
        return array_column($this->revisionRows($menu), 'id');
    }

    public function revision(int $id): ?MenuRevision
    {
        foreach ($this->revisions as $revision) {
            if ($revision->id() === $id) {
                return $revision;
            }
        }

        return null;
    }

    public function addRevision(MenuRevision $revision): void
    {
        (new ReflectionProperty(MenuRevision::class, 'id'))->setValue($revision, $this->nextId++);
        $this->revisions[] = $revision;
        $this->log[] = 'revision:'.$revision->id();
    }

    public function removeRevisions(Menu $menu, ?array $ids): void
    {
        $this->revisions = array_values(array_filter($this->revisions, static fn (MenuRevision $revision): bool => $revision->menu() !== $menu || ($ids !== null && !\in_array($revision->id(), $ids, true))));
    }

    public function itemRemoteIdTaken(string $remoteId): bool
    {
        foreach ($this->items as $item) {
            if ($item->remoteId() === $remoteId) {
                return true;
            }
        }

        return false;
    }

    public function add(Menu|MenuItem $entity): void
    {
        $this->added[] = $entity;
    }

    public function remove(Menu|MenuItem $entity): void
    {
        $this->removed[] = $entity;
    }

    public function flush(): void
    {
        foreach ($this->added as $entity) {
            $this->insert($entity);
        }
        $this->added = [];

        $removed = $this->removed;
        $this->removed = [];
        foreach ($removed as $entity) {
            $this->delete($entity, $removed);
        }
        $this->log[] = 'flush';
    }

    public function transactional(callable $work): mixed
    {
        ++$this->transactions;
        $this->log[] = 'begin';
        $result = $work();
        $this->log[] = 'commit';

        return $result;
    }

    /** Puts a menu with its items in the memory, as rows that exist (a test starts from what the database holds). */
    public function seed(Menu $menu, MenuItem ...$items): void
    {
        $this->insert($menu);
        foreach ($items as $item) {
            $this->insert($item);
        }
    }

    private function insert(Menu|MenuItem $entity): void
    {
        if ($entity->id() !== null) {
            return;
        }
        if ($entity instanceof MenuItem) {
            foreach ([$entity->menu(), $entity->parent()] as $pointedTo) {
                if ($pointedTo !== null && $pointedTo->id() === null) {
                    throw new LogicException('The row is written before the row it points to: the foreign key would refuse it.');
                }
            }
        }

        (new ReflectionProperty($entity instanceof Menu ? Menu::class : MenuItem::class, 'id'))->setValue($entity, $this->nextId++);
        if ($entity instanceof Menu) {
            $this->menus[] = $entity;
        } else {
            $this->items[] = $entity;
        }
    }

    /** @param list<Menu|MenuItem> $beingRemoved */
    private function delete(Menu|MenuItem $entity, array $beingRemoved): void
    {
        foreach ($this->items as $item) {
            $pointsTo = $entity instanceof Menu ? $item->menu() : $item->parent();
            if ($pointsTo === $entity && !\in_array($item, $beingRemoved, true)) {
                throw new LogicException('A row is removed while another row still points to it: the foreign key would refuse it.');
            }
            if ($pointsTo === $entity && \in_array($item, $beingRemoved, true) && $this->comesAfter($item, $entity, $beingRemoved)) {
                throw new LogicException('A row is removed before the rows that point to it.');
            }
        }

        if ($entity instanceof Menu) {
            $this->menus = array_values(array_filter($this->menus, static fn (Menu $menu): bool => $menu !== $entity));
        } else {
            $this->items = array_values(array_filter($this->items, static fn (MenuItem $item): bool => $item !== $entity));
        }
    }

    /**
     * @param list<Menu|MenuItem> $beingRemoved
     */
    private function comesAfter(MenuItem $item, Menu|MenuItem $entity, array $beingRemoved): bool
    {
        return array_search($item, $beingRemoved, true) > array_search($entity, $beingRemoved, true);
    }
}
